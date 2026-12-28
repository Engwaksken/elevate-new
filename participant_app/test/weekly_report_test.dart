import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:elevateher360_participant/core/theme/app_theme.dart';
import 'package:elevateher360_participant/services/api_service.dart';
import 'package:elevateher360_participant/services/workspace_api.dart';
import 'package:elevateher360_participant/workspace/weekly_report_screens.dart';
import 'package:elevateher360_participant/workspace/workspace_shell.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Answers the weekly report API with fixed JSON and records requests.
class _Fake implements HttpClientAdapter {
  final requests = <RequestOptions>[];
  String status = 'draft';
  bool future = false;
  String? problem;

  RequestOptions get lastWrite => requests.lastWhere((r) => r.method != 'GET');

  Map<String, dynamic> report({required bool mine}) => {
        'id': 7, 'week': '2027-02-01', 'range': '01 Feb to 07 Feb 2027', 'due': '2027-02-05', 'future': future, 'status': status,
        'status_label': {'draft': 'Not submitted', 'submitted': 'Awaiting review', 'returned': 'Returned for changes'}[status],
        'name': 'Stella Staff', 'mine': mine, 'editable': mine && status != 'submitted', 'late': false, 'priorities': 'Meet employers', 'challenges': null,
        'solutions': null, 'support_needed': null, 'review_comment': status == 'returned' ? 'Add the register' : null, 'reviewer': 'Lena Lead',
        'can_accept': !mine && status == 'submitted', 'can_return': !mine && status == 'submitted',
        'items': [
          {
            'task_id': 11, 'title': 'Meet five employers in Kampala about graduate placements', 'editable': true, 'left_out': false, 'status': 'completed', 'status_label': 'Done',
            'deliverable': 'Three offers', 'estimated_hours': 6.0, 'achievement': 'Placed ten women', 'achieved_value': 10.0, 'evidence': 'Register', 'evidence_name': 'offers.pdf',
            'evidence_path': '/staff/weekly-reports/evidence/3', 'kpi': 'Placements KPI', 'unit': 'women', 'countable': true, 'result_label': 'Result this week',
          },
          {'task_id': 12, 'title': 'Write the brief', 'editable': true, 'left_out': false, 'status': 'not_started', 'status_label': 'Not started', 'countable': false, 'result_label': 'Result this week'},
        ],
      };

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    requests.add(options);
    await requestStream?.drain<void>();
    ResponseBody json(Object data, [int code = 200]) =>
        ResponseBody.fromString(jsonEncode(data), code, headers: {Headers.contentTypeHeader: ['application/json']});
    final path = options.uri.path;
    if (path.endsWith('/submit') && problem != null) {
      return json({'message': problem, 'errors': {'report': [problem]}}, 422);
    }
    if (options.method != 'GET') return json({'message': 'Saved on the server.'});
    if (path.endsWith('/weekly-reports/team')) {
      return json({
        'week': '2027-02-01', 'range': '01 Feb to 07 Feb 2027', 'due': '2027-02-05', 'future': false,
        'people': [
          {'name': 'Stella Staff', 'state': 'submitted', 'state_label': 'Awaiting review', 'late': true, 'report_id': 7},
          {'name': 'Otto Officer', 'state': 'overdue', 'state_label': 'Overdue', 'late': false, 'report_id': null},
        ],
        'older': [{'report_id': 5, 'name': 'Otto Officer', 'range': '25 Jan to 31 Jan 2027'}],
      });
    }
    if (path.endsWith('/weekly-reports')) {
      return json({
        'report': report(mine: true), 'reviewers': 'Lena Lead', 'can_review': true, 'kpis': [],
        'targets': [{'title': 'Placements KPI', 'unit': 'women', 'month': {'target': 5, 'achieved': 2.5}, 'quarter': null, 'overall': {'target': 40, 'achieved': 10}, 'percent': 25}],
      });
    }
    return json({'report': report(mine: false)});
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

  // A narrow phone, tall enough to build the whole list.
  Future<void> open(WidgetTester tester, Widget home) async {
    tester.view.physicalSize = const Size(320, 2600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(MaterialApp(theme: AppTheme.light(), home: home));
    await tester.pumpAndSettle();
  }

  testWidgets('one activity is edited and saved, and the report is submitted', (tester) async {
    await open(tester, const MyWeeklyReportScreen());
    expect(find.text('Not submitted'), findsOneWidget);
    expect(find.textContaining('Reviewed by Lena Lead'), findsOneWidget);
    expect(find.text('10 women'), findsOneWidget);
    expect(find.text('Add what was achieved'), findsOneWidget);
    await tester.tap(find.text('My targets'));
    await tester.pumpAndSettle();
    expect(find.text('Month: 2.5 of 5 · Quarter: no target · Overall: 10 of 40'), findsOneWidget);

    await tester.tap(find.textContaining('Meet five employers'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextField, 'Result this week (women)'), '12,5');
    await tester.tap(find.text('Save activity'));
    await tester.pumpAndSettle();
    expect(api.lastWrite.uri.path, endsWith('/workspace/weekly-reports'));
    expect(api.lastWrite.data, {
      'week': '2027-02-01',
      'items': {
        '11': {
          'left_out': 0, 'deliverable': 'Three offers', 'estimated_hours': '6', 'task_status': 'completed',
          'achievement': 'Placed ten women', 'achieved_value': '12.5', 'evidence': 'Register',
        },
      },
    });

    api.problem = 'Say what was achieved, or why it was not done, for: Write the brief.';
    await tester.tap(find.text('Submit report'));
    await tester.pumpAndSettle();
    expect(find.text('Lena Lead will be asked to review it.'), findsOneWidget);
    await tester.tap(find.text('Submit'));
    await tester.pumpAndSettle();
    expect(find.text(api.problem!), findsOneWidget);
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    expect(api.lastWrite.data, {'week': '2027-02-01'});

    await tester.tap(find.byTooltip('Week after'));
    await tester.pumpAndSettle();
    expect(api.requests.last.uri.queryParameters['week'], '2027-02-08');
    expect(tester.takeException(), isNull);
  });

  testWidgets('a coming week is only planned, a returned one shows why', (tester) async {
    api.future = true;
    await open(tester, const MyWeeklyReportScreen());
    expect(find.text('Submit report'), findsNothing);
    await tester.tap(find.text('Write the brief'));
    await tester.pumpAndSettle();
    expect(find.text('Estimated hours'), findsWidgets);
    expect(find.text('What was achieved, or why it was not done'), findsNothing);
    await tester.tap(find.text('Save activity'));
    await tester.pumpAndSettle();
    expect(((api.lastWrite.data as Map)['items'] as Map)['12'], {'left_out': 0, 'deliverable': '', 'estimated_hours': ''});

    api
      ..future = false
      ..status = 'returned';
    await open(tester, const MyWeeklyReportScreen(key: ValueKey('returned')));
    expect(find.text('Add the register'), findsOneWidget);
    expect(find.text('Submit report'), findsOneWidget);

    api.status = 'submitted';
    await open(tester, const MyWeeklyReportScreen(key: ValueKey('submitted')));
    expect(find.text('Submit report'), findsNothing);
    await tester.tap(find.text('Take back to change'));
    await tester.pumpAndSettle();
    expect(api.lastWrite.uri.path, endsWith('/weekly-reports/7/withdraw'));
    expect(tester.takeException(), isNull);
  });

  testWidgets('a supervisor opens a report of the team and returns it', (tester) async {
    api.status = 'submitted';
    await open(tester, const TeamWeeklyReportsScreen());
    expect(find.text('Overdue'), findsOneWidget);
    expect(find.text('Other weeks waiting for you'), findsOneWidget);
    await tester.tap(find.text('Stella Staff'));
    await tester.pumpAndSettle();
    expect(find.text('Accept'), findsOneWidget);
    expect(find.text('Open my report'), findsNothing);
    await tester.tap(find.text('Return for changes'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextField, 'What should change'), 'Attach the list');
    await tester.tap(find.text('Return report'));
    await tester.pumpAndSettle();
    expect(api.lastWrite.uri.path, endsWith('/weekly-reports/7/review'));
    expect(api.lastWrite.data, {'decision': 'return', 'review_comment': 'Attach the list'});
    expect(tester.takeException(), isNull);
  });

  test('an evidence file is sent as an upload for its activity', () async {
    final file = File('${Directory.systemTemp.createTempSync('weekly').path}/list.pdf')..writeAsStringSync('x');
    addTearDown(() => file.parent.deleteSync(recursive: true));
    await WorkspaceApi.instance.saveWeeklyActivity('2027-02-01', 11, {'left_out': 0}, filePath: file.path);
    final form = api.lastWrite.data as FormData;
    expect({for (final f in form.fields) f.key: f.value}, {'week': '2027-02-01', 'items[11][left_out]': '0'});
    expect(form.files.single.key, 'items[11][file]');
  });

  test('weekly report links stay in the app', () {
    expect(placeForWork('/staff/weekly-reports'), WorkspacePlace.weeklyReports);
    expect(placeForWork('/staff/weekly-reports/team'), WorkspacePlace.teamWeeklyReports);
    expect(weeklyReportScreenFor('/staff/weekly-reports/7'), isA<WeeklyReportScreen>());
    expect(weeklyReportScreenFor('/staff/weekly-reports/evidence/7'), isNull);
    expect(weeklyReportScreenFor(null), isNull);
  });
}
