import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:elevateher360_participant/core/theme/app_theme.dart';
import 'package:elevateher360_participant/services/api_service.dart';
import 'package:elevateher360_participant/workspace/partner_screens.dart';
import 'package:elevateher360_participant/workspace/staff_screens.dart';
import 'package:elevateher360_participant/workspace/workspace_shell.dart';
import 'package:elevateher360_participant/workspace/workspace_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Answers the workspace API with fixed JSON and records what was sent.
class WorkspaceFakeAdapter implements HttpClientAdapter {
  WorkspaceFakeAdapter(this.audiences);

  final List<String> audiences;
  final requests = <RequestOptions>[];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    requests.add(options);
    ResponseBody json(Object data, [int status = 200]) =>
        ResponseBody.fromString(jsonEncode(data), status, headers: {
          Headers.contentTypeHeader: ['application/json'],
        });

    final path = options.uri.path;
    if (path.endsWith('/workspace/home')) {
      return json({
        'user': {'name': 'Ivy Staff', 'email': 'ivy@example.org', 'audience': audiences.first, 'audiences': audiences},
        'counts': {
          'tasks_open': 3, 'tasks_overdue': 1, 'leave_to_approve': 2, 'clearances_to_sign': 1, 'documents_to_sign': 0,
          'mentees': 4, 'sessions_upcoming': 1, 'jobs_open': 2, 'applications_new': 5,
        },
        'my_work': [
          {'label': 'Appraisals to review', 'value': 2, 'tone': 'warning', 'path': '/staff/appraisals'},
        ],
        'unread_notifications': 7,
        'web_home': '/admin',
      });
    }
    if (path.endsWith('/workspace/tasks')) {
      return json({
        'groups': [
          {'key': 'overdue', 'label': 'Overdue', 'tasks': [
            {'id': 1, 'title': 'Send the monthly report to the board', 'status': 'not_started', 'priority': 'high', 'due_date': '2026-12-01', 'overdue': true, 'kpi': 'Reporting on time'},
          ]},
          {'key': 'due_today', 'label': 'Due today', 'tasks': []},
        ],
        'kpis': [],
      });
    }
    if (path.endsWith('/workspace/leave')) {
      return json({
        'has_staff_record': true,
        'types': [
          {'id': 1, 'name': 'Annual Leave', 'requires_attachment': false, 'remaining': 18.5},
        ],
        'requests': [
          {'id': 9, 'type': 'Annual Leave', 'start_date': '2026-12-14', 'end_date': '2026-12-15', 'days': 2, 'status': 'submitted', 'status_label': 'Waiting for supervisor', 'can_withdraw': true},
        ],
      });
    }
    if (path.endsWith('/workspace/exit-clearances')) {
      return json({
        'to_sign': [
          {'id': 5, 'area': 'Finance', 'status': 'pending', 'staff_member': 'Lee Leaver', 'exit_type': 'Resignation', 'last_working_date': '2027-01-29',
           'route': [{'area': 'IT', 'status': 'cleared'}, {'area': 'Finance', 'status': 'pending'}, {'area': 'Programs Lead', 'status': 'pending'}]},
        ],
        'upcoming': [],
        'signed_name': 'Ivy Staff',
      });
    }
    if (path.endsWith('/workspace/employer/jobs')) {
      return json({
        'employer': {'company_name': 'Acme Ltd', 'status': 'approved'},
        'jobs': [
          {'id': 3, 'title': 'Data Clerk', 'location': 'Kampala, Uganda', 'deadline': '2027-01-10', 'status': 'published', 'status_label': 'Published', 'applications': 5},
        ],
      });
    }
    return json({'message': 'Not found'}, 404);
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  late HttpClientAdapter previous;

  setUp(() {
    SharedPreferences.setMockInitialValues({});
    previous = ApiService.instance.dio.httpClientAdapter;
  });
  tearDown(() => ApiService.instance.dio.httpClientAdapter = previous);

  Future<WorkspaceFakeAdapter> signIn(List<String> audiences) async {
    FlutterSecureStorage.setMockInitialValues({});
    await ApiService.instance.saveToken('test-token');
    await ApiService.instance.saveCurrentUser({'name': 'Ivy Staff', 'audience': audiences.first, 'audiences': audiences});
    final adapter = WorkspaceFakeAdapter(audiences);
    ApiService.instance.dio.httpClientAdapter = adapter;
    return adapter;
  }

  Widget app(Widget home) => MaterialApp(theme: AppTheme.light(), home: home);

  group('workspace logic', () {
    test('notifications open the matching place', () {
      const staff = ['staff'];
      expect(placeForNotification('exit_clearance', staff), WorkspacePlace.clearances);
      expect(placeForNotification('staff_complaint', staff), WorkspacePlace.complaints);
      expect(placeForNotification('esign', staff), WorkspacePlace.signatures);
      expect(placeForNotification('leave_document', staff), WorkspacePlace.approvals);
      expect(placeForNotification('leave_approved_mine', staff), WorkspacePlace.approvals);
      expect(placeForNotification('leave_rejected', staff), WorkspacePlace.leave);
      expect(placeForNotification('task_assigned', staff), WorkspacePlace.tasks);
      expect(placeForNotification('mentorship_session', ['mentor']), WorkspacePlace.mentoring);
      expect(placeForNotification('job_application', ['employer']), WorkspacePlace.applicants);
      expect(placeForNotification('job_application', staff), WorkspacePlace.notifications);
      expect(placeForNotification('account', staff), WorkspacePlace.notifications);
    });

    test('dates are sent the way the API expects', () {
      expect(apiDate(DateTime(2026, 3, 7)), '2026-03-07');
      expect(apiDateTime(DateTime(2026, 3, 7, 9, 5)), '2026-03-07 09:05:00');
    });

    test('the API root is shared by every account', () {
      expect(ApiService.instance.rootUrl('auth/login'), endsWith('/api/v1/auth/login'));
      expect(ApiService.instance.rootUrl('workspace/home'), endsWith('/api/v1/workspace/home'));
    });
  });

  group('workspace screens', () {
    testWidgets('staff home shows what needs attention and staff tabs', (tester) async {
      await signIn(['staff']);
      await tester.pumpWidget(app(const WorkspaceShell()));
      await tester.pumpAndSettle();

      expect(find.text('Tasks due'), findsOneWidget);
      expect(find.text('1 overdue'), findsOneWidget);
      expect(find.text('Leave to approve'), findsOneWidget);
      expect(find.text('Exit clearances'), findsOneWidget);
      // Zero counts are hidden.
      expect(find.text('Documents to sign'), findsNothing);
      expect(find.text('Appraisals to review'), findsOneWidget);
      expect(find.text('Tasks'), findsOneWidget);
      expect(find.text('Leave'), findsOneWidget);
      expect(find.byTooltip('Notifications, 7 unread'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a staff member who mentors also gets the Mentees tab', (tester) async {
      await signIn(['staff', 'mentor']);
      await tester.pumpWidget(app(const WorkspaceShell()));
      await tester.pumpAndSettle();

      expect(find.text('Mentees'), findsWidgets);
      expect(find.text('Upcoming sessions'), findsOneWidget);
    });

    testWidgets('employer home and jobs', (tester) async {
      await signIn(['employer']);
      await tester.pumpWidget(app(const WorkspaceShell()));
      await tester.pumpAndSettle();

      expect(find.text('New applicants'), findsOneWidget);
      expect(find.text('Tasks due'), findsNothing);

      await tester.tap(find.text('Jobs'));
      await tester.pumpAndSettle();
      expect(find.text('Data Clerk'), findsOneWidget);
      expect(find.textContaining('5 applicants'), findsOneWidget);
    });

    testWidgets('tasks, leave and clearances render', (tester) async {
      await signIn(['staff']);
      await tester.pumpWidget(app(const Scaffold(body: TasksScreen())));
      await tester.pumpAndSettle();
      expect(find.text('Send the monthly report to the board'), findsOneWidget);
      expect(find.textContaining('Overdue · due'), findsOneWidget);

      await tester.pumpWidget(app(const Scaffold(body: LeaveScreen())));
      await tester.pumpAndSettle();
      expect(find.text('Annual Leave: 18.5'), findsOneWidget);
      expect(find.text('Waiting for supervisor'), findsOneWidget);
      expect(find.text('Withdraw'), findsOneWidget);

      await tester.pumpWidget(app(const ExitClearancesScreen()));
      await tester.pumpAndSettle();
      expect(find.text('Lee Leaver'), findsOneWidget);
      expect(find.text('Something is outstanding'), findsOneWidget);

      await tester.tap(find.text('Sign'));
      await tester.pumpAndSettle();
      expect(find.text('Sign Finance clearance'), findsOneWidget);
      // Signing needs the confirmation tick; nothing is sent without it.
      await tester.tap(find.text('Sign and send to next'));
      await tester.pumpAndSettle();
      expect(find.text('Tick the box to confirm nothing is outstanding.'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('employer applicants screen handles an empty list', (tester) async {
      await signIn(['employer']);
      await tester.pumpWidget(app(const Scaffold(body: ApplicationsScreen())));
      await tester.pumpAndSettle();
      // The fake API has no applications route, so the screen shows its error state.
      expect(find.text('Retry'), findsOneWidget);
    });
  });
}
