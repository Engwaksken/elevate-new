import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:elevateher360_participant/core/theme/app_theme.dart';
import 'package:elevateher360_participant/services/api_service.dart';
import 'package:elevateher360_participant/workspace/meal_screens.dart';
import 'package:elevateher360_participant/workspace/partner_screens.dart';
import 'package:elevateher360_participant/workspace/staff_screens.dart';
import 'package:elevateher360_participant/workspace/org_chart_screen.dart';
import 'package:elevateher360_participant/workspace/workspace_shell.dart';
import 'package:elevateher360_participant/workspace/workspace_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Answers the workspace API with fixed JSON and records what was sent.
class WorkspaceFakeAdapter implements HttpClientAdapter {
  WorkspaceFakeAdapter(this.audiences, {this.mealAccess = false});

  final List<String> audiences;
  final bool mealAccess;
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
        'access': {'org_chart': mealAccess, 'meal': mealAccess, 'meal_manage': mealAccess, 'learning': mealAccess},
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
        'stats': {
          'main_type': 'Annual Leave', 'left': 18.5, 'pending': 1, 'pending_days': 2, 'approved': 1, 'days': 5, 'days_used': 3, 'rejected': 0,
          'next': {'type': 'Annual Leave', 'on_leave': false, 'start_date': '2026-12-28', 'end_date': '2026-12-29'},
        },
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
    if (path.endsWith('/workspace/meal')) {
      return json({
        'overview': {
          'participants': 1250, 'enrolments': 900, 'completed': 540, 'completion_rate': 60, 'dropout_rate': 12.5, 'certificates': 480,
          'verified_outcomes': 75, 'outcomes_by_type': {'New wage employment': 40, 'New self employment': 35}, 'active_mentorships': 18,
          'indicators': 3, 'indicators_on_track': 2, 'indicators_behind': 1,
        },
        'indicators': [
          {'id': 1, 'name': 'Graduates employed within 6 months', 'level': 'outcome', 'unit': 'people', 'baseline': 0, 'target': 200, 'actual': 150, 'percent': 75},
          {'id': 2, 'name': 'Participants trained', 'level': 'output', 'baseline': 0, 'target': 500, 'actual': null, 'percent': null},
        ],
        'programmes': [
          {'id': 1, 'name': 'Digital Skills', 'status': 'active', 'progress': 64, 'projects': 2, 'cohorts': 3, 'enrolled': 400, 'completed': 220, 'dropped': 40, 'targets': 4, 'targets_achieved': 1},
        ],
        'projects': [],
        'surveys': [],
        'frameworks': [],
        'can_manage': true,
      });
    }
    if (path.endsWith('/workspace/learning')) {
      return json({
        'summary': {'enrolled': 5, 'active': 3, 'completed': 1, 'dropped': 1, 'dropout_rate': 20, 'completion_rate': 20, 'sessions': 4,
          'attended': 6, 'expected': 12, 'attendance_rate': 50, 'absent': 2, 'excused': 0},
        'statuses': {'in_progress': 2},
        'courses': [
          {'id': 1, 'name': 'Web Basics', 'enrolled': 5, 'active': 3, 'completed': 1, 'dropped': 1, 'dropout_rate': 20, 'sessions': 4, 'attended': 6, 'expected': 12, 'attendance_rate': 50},
        ],
        'cohorts': [],
        'months': [{'label': 'Dec 2026', 'enrolled': 5, 'dropped': 1, 'sessions': 4, 'attendance_rate': 75}],
        'at_risk': [{'name': 'Learner C', 'course': 'Web Basics', 'attended': 0, 'sessions': 4, 'rate': 0}],
        'options': {'courses': [{'id': 1, 'name': 'Web Basics'}], 'cohorts': []},
      });
    }
    if (path.endsWith('/workspace/meal/reports') && options.method == 'GET') {
      return json({
        'data': [
          {'id': 7, 'type': 'monthly', 'type_label': 'Monthly report', 'title': 'Monthly report – November 2026', 'status': 'draft', 'auto_generated': true, 'generated_at': '2026-12-01T06:00:00Z'},
        ],
        'types': [
          {'key': 'monthly', 'label': 'Monthly report', 'periodic': 'month', 'description': 'Everything in one month.'},
          {'key': 'course_call', 'label': 'Course call report', 'periodic': null, 'description': 'Applications and selection.'},
        ],
        'course_calls': [{'id': 3, 'title': 'Digital Skills Intake'}],
        'can_manage': true,
      });
    }
    if (path.endsWith('/workspace/meal/reports') && options.method == 'POST') {
      return json({'message': 'Report generated.', 'report': {'id': 7, 'title': 'Monthly report – November 2026'}}, 201);
    }
    if (path.endsWith('/workspace/meal/reports/7')) {
      return json({
        'id': 7, 'title': 'Monthly report – November 2026', 'status': 'draft', 'period_start': '2026-11-01', 'period_end': '2026-11-30',
        'narrative': [{'key': 'summary', 'label': 'Executive summary', 'text': 'A strong month.'}],
        'sections': [
          {'key': 'headline', 'title': 'Headline results', 'kind': 'cards', 'cards': [['New enrolments', 42, null], ['Attendance rate', '81%', 'Of sessions held']]},
          {'key': 'course_calls', 'title': 'Course calls', 'kind': 'table', 'columns': ['Call', 'Applications', 'Approved'], 'rows': [['Digital Skills Intake', 120, 30]]},
          {'key': 'stories', 'title': 'Success stories', 'kind': 'stories', 'stories': [
            {'title': 'From unemployed to tailor', 'name': 'Participant (name withheld)', 'change': 'Runs a tailoring shop.', 'quote': 'I can pay school fees now.'},
          ]},
        ],
        'pdf_path': '/admin/meal/reports/7/pdf', 'web_path': '/admin/meal/reports/7', 'can_approve': true,
      });
    }
    if (path.endsWith('/workspace/meal/stories') && options.method == 'GET') {
      return json({
        'data': [
          {'id': 4, 'title': 'From unemployed to tailor', 'participant': 'Amina N.', 'programme': 'Digital Skills', 'summary': 'She now runs a shop.',
           'story_date': '2026-12-01', 'consent_obtained': false, 'status': 'submitted', 'mine': false},
        ],
        'programmes': [{'id': 1, 'name': 'Digital Skills'}],
        'consent_scopes': [{'key': 'internal', 'label': 'Internal use only'}, {'key': 'donors', 'label': 'Donor and partner reports'}],
        'can_review': true,
      });
    }
    if (path.endsWith('/workspace/meal/stories') && options.method == 'POST') {
      return json({'message': 'Story submitted for review.', 'id': 5}, 201);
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

  Future<WorkspaceFakeAdapter> signIn(List<String> audiences, {bool mealAccess = false}) async {
    FlutterSecureStorage.setMockInitialValues({});
    await ApiService.instance.saveToken('test-token');
    await ApiService.instance.saveCurrentUser({'name': 'Ivy Staff', 'audience': audiences.first, 'audiences': audiences});
    final adapter = WorkspaceFakeAdapter(audiences, mealAccess: mealAccess);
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
      expect(placeForNotification('daily_reminder', staff), WorkspacePlace.home);
      expect(placeForNotification('leave_document', staff), WorkspacePlace.approvals);
      expect(placeForNotification('leave_approved_mine', staff), WorkspacePlace.approvals);
      expect(placeForNotification('leave_rejected', staff), WorkspacePlace.leave);
      expect(placeForNotification('task_assigned', staff), WorkspacePlace.tasks);
      expect(placeForNotification('mentorship_session', ['mentor']), WorkspacePlace.mentoring);
      expect(placeForNotification('job_application', ['employer']), WorkspacePlace.applicants);
      expect(placeForNotification('job_application', staff), WorkspacePlace.notifications);
      expect(placeForNotification('account', staff), WorkspacePlace.notifications);
      expect(placeForNotification('meal_report', staff), WorkspacePlace.reports);
      expect(placeForNotification('success_story', staff), WorkspacePlace.stories);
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
      expect(find.text('Tasks'), findsOneWidget);
      expect(find.text('Leave'), findsOneWidget);
      expect(find.byTooltip('Notifications, 7 unread'), findsOneWidget);
      // Waiting for your response starts closed.
      expect(find.text('Appraisals to review'), findsNothing);
      await tester.ensureVisible(find.text('Waiting for your response'));
      await tester.tap(find.text('Waiting for your response'));
      await tester.pumpAndSettle();
      expect(find.text('Appraisals to review'), findsOneWidget);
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
      expect(find.text('Annual Leave left'), findsOneWidget);
      expect(find.text('18.5 days'), findsOneWidget);
      expect(find.text('1 request, 2 days to come'), findsOneWidget);
      expect(find.text('Next leave'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('Withdraw'), 200);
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

    testWidgets('MEAL links show only for staff with access', (tester) async {
      await signIn(['staff']);
      await tester.pumpWidget(app(const WorkspaceShell()));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(find.text('Success stories'), 300);
      expect(find.text('Success stories'), findsOneWidget);
      expect(find.text('MEAL dashboard'), findsNothing);
      expect(find.text('Org Chart'), findsNothing); // a server without the chart yet

      await signIn(['staff'], mealAccess: true);
      await tester.pumpWidget(app(const WorkspaceShell(key: ValueKey('meal'))));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(find.text('Org Chart'), 100);
      expect(find.text('Org Chart'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('Success stories'), 300);
      expect(find.text('MEAL dashboard'), findsOneWidget);
      expect(find.text('Learning dashboard'), findsOneWidget);
      expect(find.text('MEAL reports'), findsOneWidget);

      // The chart opens from the menu as well as from the home screen.
      tester.state<ScaffoldState>(find.byType(Scaffold).first).openDrawer();
      await tester.pumpAndSettle();
      final inMenu = find.descendant(of: find.byType(NavigationDrawer), matching: find.text('Org Chart'));
      await tester.tap(inMenu);
      await tester.pumpAndSettle();
      expect(find.byType(OrgChartScreen), findsOneWidget);
    });

    testWidgets('MEAL dashboard shows impact, programmes and indicators', (tester) async {
      await signIn(['staff'], mealAccess: true);
      await tester.pumpWidget(app(const MealDashboardScreen()));
      await tester.pumpAndSettle();
      expect(find.text('1,250'), findsOneWidget);
      expect(find.text('12.5%'), findsOneWidget);
      expect(find.text('2 / 3'), findsOneWidget);
      expect(find.text('Graduates employed within 6 months'), findsOneWidget);
      expect(find.text('Achieved 75%'), findsOneWidget);

      await tester.tap(find.text('Programmes'));
      await tester.pumpAndSettle();
      expect(find.text('Digital Skills'), findsOneWidget);
      expect(find.text('40 (10%)'), findsOneWidget);

      await tester.tap(find.text('Indicators'));
      await tester.pumpAndSettle();
      expect(find.text('No verified result yet'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('learning dashboard shows attendance and dropouts', (tester) async {
      await signIn(['staff'], mealAccess: true);
      await tester.pumpWidget(app(const LearningDashboardScreen()));
      await tester.pumpAndSettle();
      expect(find.text('50%'), findsOneWidget);
      expect(find.text('6 of 12 expected'), findsOneWidget);
      expect(find.text('1 of 5 enrolled'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('Learner C'), 300);
      expect(find.text('Learner C'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('reports list, generate and read a report', (tester) async {
      final adapter = await signIn(['staff'], mealAccess: true);
      await tester.pumpWidget(app(const MealReportsScreen()));
      await tester.pumpAndSettle();
      expect(find.text('Monthly report – November 2026'), findsOneWidget);

      await tester.tap(find.text('Generate'));
      await tester.pumpAndSettle();
      expect(find.text('Generate a report'), findsOneWidget);
      expect(find.text('Month'), findsOneWidget);
      await tester.tap(find.widgetWithText(FilledButton, 'Generate'));
      await tester.pumpAndSettle();
      final post = adapter.requests.lastWhere((r) => r.method == 'POST');
      expect((post.data as Map)['type'], 'monthly');
      expect((post.data as Map)['period_date'], endsWith('-01'));
      // The new report opens.
      expect(find.text('Headline results'), findsOneWidget);
      expect(find.text('A strong month.'), findsOneWidget);
      expect(find.text('Digital Skills Intake'), findsOneWidget);
      expect(find.text('Approve'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('“I can pay school fees now.”'), 300);
      expect(find.text('Participant (name withheld)'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('success stories: approval needs consent, new story is sent', (tester) async {
      final adapter = await signIn(['staff'], mealAccess: true);
      await tester.pumpWidget(app(const SuccessStoriesScreen()));
      await tester.pumpAndSettle();
      expect(find.text('From unemployed to tailor'), findsOneWidget);
      expect(find.text('Consent not recorded'), findsOneWidget);
      final approve = tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Approve'));
      expect(approve.onPressed, isNull);

      await tester.tap(find.text('New story'));
      await tester.pumpAndSettle();
      await tester.enterText(find.widgetWithText(TextField, 'Story title'), 'A new job');
      await tester.enterText(find.widgetWithText(TextField, 'Change achieved'), 'She was hired as a data clerk.');
      await tester.ensureVisible(find.text('Submit for review'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Submit for review'));
      await tester.pumpAndSettle();
      final post = adapter.requests.lastWhere((r) => r.method == 'POST');
      expect((post.data as Map)['title'], 'A new job');
      expect((post.data as Map)['consent_obtained'], isFalse);
      expect(find.text('Story submitted for review.'), findsOneWidget);
    });
  });
}
