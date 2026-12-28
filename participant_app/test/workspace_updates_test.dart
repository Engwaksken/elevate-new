import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:elevateher360_participant/core/theme/app_theme.dart';
import 'package:elevateher360_participant/services/api_service.dart';
import 'package:elevateher360_participant/widgets/login_guides.dart';
import 'package:elevateher360_participant/workspace/home_folds.dart';
import 'package:elevateher360_participant/workspace/kpi_screens.dart';
import 'package:elevateher360_participant/workspace/org_chart_screen.dart';
import 'package:elevateher360_participant/workspace/workspace_notifications.dart';
import 'package:elevateher360_participant/workspace/workspace_shell.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

const _kpi = {
  'id': 4, 'kra': 'Reporting', 'title': 'Monthly reports on time', 'target': '12', 'unit': 'reports', 'weight': 40.0, 'status': 'draft',
};

/// Answers the KPI and notification API with fixed JSON and records requests.
class _Fake implements HttpClientAdapter {
  final requests = <RequestOptions>[];
  final read = <int>{};
  bool boardApproval = false;

  RequestOptions get lastWrite => requests.lastWhere((r) => r.method != 'GET');

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    requests.add(options);
    ResponseBody json(Object data, [int status = 200]) => ResponseBody.fromString(jsonEncode(data), status, headers: {
          Headers.contentTypeHeader: ['application/json'],
        });
    final path = options.uri.path;
    if (path.endsWith('/read-selected')) {
      read.addAll(((options.data as Map)['ids'] as List).cast<int>());
      return json({'message': '2 notifications marked as read.', 'updated': 2});
    }
    if (path.endsWith('/workspace/notifications')) {
      return json({
        'data': [
          for (var i = 1; i <= 3; i++)
            {'id': i, 'type': 'system', 'title': 'Notice $i', 'message': 'Text', 'read_at': read.contains(i) ? '2026-12-01T00:00:00Z' : null, 'created_at': '2026-12-01T00:00:00Z'},
        ],
      });
    }
    if (options.method != 'GET') {
      if (options.data is Map && (options.data as Map)['title'] == '') {
        return json({'message': 'Invalid', 'errors': {'title': ['The title field is required.']}}, 422);
      }
      return json({'message': 'Saved on the server.'});
    }
    if (path.endsWith('/workspace/kpis')) {
      return json({
        'has_staff_record': true,
        'board_approval': boardApproval,
        'contract': {'start_date': '2026-07-01', 'end_date': '2027-06-30'},
        'kpis': [
          _kpi,
          {..._kpi, 'id': 5, 'title': 'Graduates placed', 'kra': 'Placement', 'status': 'returned', 'review_comment': 'Raise the target'},
        ],
        'total_weight': 80,
        'can_submit': true,
        'can_manage_staff': true,
        'to_review': [
          {'employee_id': 9, 'name': 'Olivia Officer', 'kpis': [{..._kpi, 'id': 21, 'title': 'Partners signed'}, {..._kpi, 'id': 22, 'title': 'Visits made'}]},
        ],
      });
    }
    if (path.endsWith('/workspace/org-chart')) {
      Map<String, dynamic> person(int id, String name, String? title, [List<Map<String, dynamic>> team = const [], int reports = 0]) =>
          {'id': id, 'name': name, 'title': title, 'department': null, 'reports': reports, 'children': team};
      return json({
        'tree': [
          person(1, 'Dora Director', 'Executive Director', [
            person(2, 'Lena Lead', 'Programmes Lead', [person(3, 'Olivia Officer', 'Programme Officer')], 1),
          ], 2),
        ],
        'unplaced': [person(4, 'Lola Loose', null)],
        'total': 4,
      });
    }
    if (path.endsWith('/workspace/staff-kpis')) {
      return json({
        'data': [
          {'id': 9, 'name': 'Olivia Officer', 'position': 'Programme Officer', 'kpis': 2, 'approved': 1, 'submitted': 1, 'total_weight': 100},
        ],
        'last_page': 1,
      });
    }
    if (path.endsWith('/workspace/staff-kpis/9')) {
      return json({'employee': {'id': 9, 'name': 'Olivia Officer'}, 'contract': null, 'kpis': [{..._kpi, 'status': 'approved'}], 'total_weight': 100});
    }
    return json({'message': 'Not found'}, 404);
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  late _Fake api;
  late HttpClientAdapter previous;

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
    SharedPreferences.setMockInitialValues({});
    api = _Fake();
    previous = ApiService.instance.dio.httpClientAdapter;
    ApiService.instance.dio.httpClientAdapter = api;
  });
  tearDown(() => ApiService.instance.dio.httpClientAdapter = previous);

  Widget app(Widget home) => MaterialApp(theme: AppTheme.light(), home: home);

  testWidgets('org chart opens teams and finds people with their supervisor', (tester) async {
    tester.view.physicalSize = const Size(320, 1100);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(app(const OrgChartScreen()));
    await tester.pumpAndSettle();
    expect(find.text('WITU Org Chart'), findsOneWidget);
    expect(find.text('Lena Lead'), findsOneWidget);
    expect(find.text('Olivia Officer'), findsNothing);
    expect(find.text('Not on the chart yet'), findsOneWidget);
    expect(find.text('Lola Loose'), findsOneWidget);

    await tester.tap(find.text('Lena Lead'));
    await tester.pumpAndSettle();
    expect(find.text('Olivia Officer'), findsOneWidget);
    await tester.tap(find.text('Collapse all'));
    await tester.pumpAndSettle();
    expect(find.text('Lena Lead'), findsNothing);
    await tester.tap(find.text('Expand all'));
    await tester.pumpAndSettle();
    expect(find.text('Olivia Officer'), findsOneWidget);

    await tester.enterText(find.byType(TextField), 'programme officer');
    await tester.pumpAndSettle();
    expect(find.textContaining('Reports to Lena Lead'), findsOneWidget);
    expect(find.text('Dora Director'), findsNothing);
    await tester.enterText(find.byType(TextField), 'nobody');
    await tester.pumpAndSettle();
    expect(find.text('No one found.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('KPI wording names the Board Chair only for the Executive Director', (tester) async {
    tester.view.physicalSize = const Size(400, 2400);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    for (final board in [true, false]) {
      api.boardApproval = board;
      await tester.pumpWidget(app(MyKpisScreen(key: ValueKey(board))));
      await tester.pumpAndSettle();
      expect(find.text('Your KPIs are private'), board ? findsOneWidget : findsNothing);
      await tester.tap(find.text('Submit for approval'));
      await tester.pumpAndSettle();
      expect(find.textContaining(board ? 'The Board Chair will be asked' : 'Your supervisor will be asked'), findsOneWidget);
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();
    }
  });

  testWidgets('tasks and responses share a row, start closed and open one at a time', (tester) async {
    tester.view.physicalSize = const Size(320, 700);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    String? opened;
    await tester.pumpWidget(app(Scaffold(
      body: SingleChildScrollView(
        child: HomeFolds(
          today: const {
            'overdue': 1, 'due_today': 2, 'to_do': 5, 'done': 1,
            'top': [{'id': 1, 'title': 'Send the board report', 'priority': 'urgent', 'due_date': '2026-12-01', 'overdue': true}],
          },
          work: const [
            {'label': 'Appraisals to review', 'value': 2, 'tone': 'warning', 'path': '/staff/appraisals/team'},
            {'label': 'My leave awaiting approval', 'value': 1, 'tone': 'default', 'path': '/staff/hr'},
            {'label': 'Documents to sign', 'value': 0, 'tone': 'warning', 'path': '/staff/signatures'},
          ],
          onOpenTasks: () => opened = 'tasks',
          onOpenWork: (path) => opened = path,
        ),
      ),
    )));

    expect(tester.getTopLeft(find.text('My tasks today')).dy, tester.getTopLeft(find.text('Waiting for your response')).dy);
    expect(find.text('5 to do, 1 overdue'), findsOneWidget);
    expect(find.text('2 to respond to'), findsOneWidget);
    expect(find.text('Send the board report'), findsNothing);

    await tester.tap(find.text('My tasks today'));
    await tester.pumpAndSettle();
    expect(find.text('Send the board report'), findsOneWidget);
    expect(find.text('Show all tasks (4 more)'), findsOneWidget);

    await tester.tap(find.text('Waiting for your response'));
    await tester.pumpAndSettle();
    expect(find.text('Send the board report'), findsNothing);
    expect(find.text('With others'), findsOneWidget);
    expect(find.text('Documents to sign'), findsNothing);
    await tester.tap(find.text('Appraisals to review'));
    expect(opened, '/staff/appraisals/team');
    expect(tester.takeException(), isNull);
  });

  test('links that the app can show itself stay in the app', () {
    expect(placeForWork('/staff/signatures'), WorkspacePlace.signatures);
    expect(placeForWork('/staff/appraisals/team'), isNull);
    expect(placeForNotification('performance /staff/kpis', ['staff']), WorkspacePlace.kpis);
  });

  testWidgets('several notifications are selected and marked read', (tester) async {
    await tester.pumpWidget(app(const WorkspaceNotificationsScreen()));
    await tester.pumpAndSettle();
    expect(find.byType(Checkbox), findsNothing);

    await tester.longPress(find.text('Notice 1'));
    await tester.pumpAndSettle();
    expect(find.text('1 selected'), findsOneWidget);
    await tester.tap(find.byTooltip('Select all unread'));
    await tester.pumpAndSettle();
    expect(find.text('3 selected'), findsOneWidget);
    await tester.tap(find.text('Notice 3'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Mark selected as read'));
    await tester.pumpAndSettle();

    expect((api.lastWrite.data as Map)['ids'], [1, 2]);
    expect(find.text('2 notifications marked as read.'), findsOneWidget);
    expect(find.byType(Checkbox), findsNothing);
    expect(find.bySemanticsLabel(RegExp('^Unread')), findsOneWidget);
  });

  testWidgets('staff see, add and submit their KPIs; supervisors approve', (tester) async {
    tester.view.physicalSize = const Size(400, 2400);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(app(const MyKpisScreen()));
    await tester.pumpAndSettle();
    expect(find.text('Total weight 80%, should be 100%'), findsOneWidget);
    expect(find.text('0 of 2'), findsOneWidget);
    expect(find.text('1 returned'), findsOneWidget);
    expect(find.text('80%'), findsOneWidget);
    expect(find.text('Reviewer: Raise the target'), findsOneWidget);
    expect(find.text('Weight 40% · Target 12 reports'), findsWidgets);

    // Untick one, approve the other.
    await tester.tap(find.text('Visits made'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Approve'));
    await tester.pumpAndSettle();
    expect(api.lastWrite.uri.path, endsWith('/kpis/review/9'));
    expect(api.lastWrite.data, {'kpi_ids': [21], 'decision': 'approve'});

    await tester.tap(find.text('Add KPI'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Save KPI'));
    await tester.pumpAndSettle();
    expect(find.text('The title field is required.'), findsWidgets);
    await tester.enterText(find.widgetWithText(TextField, 'KPI'), 'Trainings held');
    await tester.enterText(find.widgetWithText(TextField, 'Weight %'), '20');
    await tester.tap(find.text('Save KPI'));
    await tester.pumpAndSettle();
    expect(api.lastWrite.uri.path, endsWith('/workspace/kpis'));
    expect((api.lastWrite.data as Map)['title'], 'Trainings held');
    expect(find.text('Save KPI'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a manager opens a staff member and edits a KPI', (tester) async {
    await tester.pumpWidget(app(const StaffKpisScreen()));
    await tester.pumpAndSettle();
    expect(find.textContaining('2 KPIs, 1 approved, weight 100%'), findsOneWidget);
    await tester.tap(find.text('Olivia Officer'));
    await tester.pumpAndSettle();
    expect(find.text('Total weight 100%'), findsOneWidget);
    await tester.tap(find.text('Monthly reports on time'));
    await tester.pumpAndSettle();
    expect(find.text('Saving approves this KPI and tells Olivia Officer.'), findsOneWidget);
    await tester.ensureVisible(find.text('Save KPI'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Save KPI'));
    await tester.pumpAndSettle();
    expect(api.lastWrite.method, 'PUT');
    expect(api.lastWrite.uri.path, endsWith('/staff-kpis/kpi/4'));
    expect((api.lastWrite.data as Map)['weight'], '40');
  });

  testWidgets('sign-in guides are grouped by audience and hidden when there are none', (tester) async {
    await tester.pumpWidget(app(Scaffold(body: LoginGuides(load: () async => const []))));
    await tester.pumpAndSettle();
    expect(find.text('Need help? Read the guides'), findsNothing);

    await tester.pumpWidget(app(Scaffold(
      body: LoginGuides(
        key: const ValueKey('some'),
        load: () async => [
          {'audience': 'mentor', 'label': 'Mentor', 'links': [{'title': 'Mentor handbook', 'url': 'https://example.org/m.pdf'}]},
        ],
      ),
    )));
    await tester.pumpAndSettle();
    expect(find.text('Mentor handbook'), findsNothing);
    await tester.tap(find.text('Mentor guides'));
    await tester.pumpAndSettle();
    expect(find.text('Mentor handbook'), findsOneWidget);
  });
}
