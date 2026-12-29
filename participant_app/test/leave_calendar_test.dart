import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:elevateher360_participant/core/theme/app_theme.dart';
import 'package:elevateher360_participant/services/api_service.dart';
import 'package:elevateher360_participant/workspace/leave_calendar_screen.dart';
import 'package:elevateher360_participant/workspace/staff_screens.dart';
import 'package:elevateher360_participant/workspace/workspace_shell.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _Fake implements HttpClientAdapter {
  final requests = <RequestOptions>[];
  bool calendar = true;

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    requests.add(options);
    final Object data;
    if (options.uri.path.endsWith('/leave-calendar')) {
      final december = (options.uri.queryParameters['month'] ?? '2026-12') == '2026-12';
      data = {
        'month': december ? '2026-12' : options.uri.queryParameters['month'],
        'title': december ? 'December 2026' : 'Another month',
        'today': '2026-12-29',
        'departments': [{'id': 4, 'name': 'Finance'}],
        'entries': december
            ? [
                {'id': 1, 'name': 'Amina Nakato', 'department': 'Finance', 'type': 'Annual Leave', 'start_date': '2026-12-21', 'end_date': '2026-12-31', 'days': 8},
                {'id': 2, 'name': 'Brian Okello', 'department': null, 'type': 'On leave', 'start_date': '2026-12-03', 'end_date': '2026-12-03', 'days': 1},
              ]
            : [],
        'days': [
          for (var d = 1; d <= (december ? 31 : 30); d++)
            {
              'date': '${december ? '2026-12' : options.uri.queryParameters['month']}-${'$d'.padLeft(2, '0')}',
              'holiday': december && d == 25 ? 'Christmas Day' : null,
              'away': [if (december && const [21, 22, 23, 24, 28, 29, 30, 31].contains(d)) 1, if (december && d == 3) 2],
            },
        ],
      };
    } else {
      data = {'has_staff_record': true, 'can_see_calendar': calendar, 'types': [], 'requests': []};
    }
    return ResponseBody.fromString(jsonEncode(data), 200, headers: {Headers.contentTypeHeader: ['application/json']});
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

  Future<void> open(WidgetTester tester, Widget home, {double textScale = 1}) async {
    tester.view.physicalSize = const Size(320, 2000);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(MaterialApp(
      theme: AppTheme.light(),
      builder: (context, child) => MediaQuery(data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)), child: child!),
      home: home,
    ));
    await tester.pumpAndSettle();
  }

  testWidgets('the month lists everyone, a day lists only who is away', (tester) async {
    await open(tester, const LeaveCalendarScreen());
    expect(find.text('Away in December 2026'), findsOneWidget);
    expect(find.text('Annual Leave · 8 days\n21 Dec 2026 to 31 Dec 2026\nFinance'), findsOneWidget);
    expect(find.text('On leave · 1 day\n3 Dec 2026'), findsOneWidget);

    await tester.tap(find.text('3'));
    await tester.pumpAndSettle();
    expect(find.text('Away on 3 Dec 2026'), findsOneWidget);
    expect(find.text('Brian Okello'), findsOneWidget);
    expect(find.text('Amina Nakato'), findsNothing);

    await tester.tap(find.text('25'));
    await tester.pumpAndSettle();
    expect(find.text('Public holiday: Christmas Day'), findsOneWidget);
    expect(find.text('No one is on approved leave this day.'), findsOneWidget);

    await tester.tap(find.text('Whole month'));
    await tester.pumpAndSettle();
    expect(find.text('Amina Nakato'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('months and departments are asked for together, across the year end', (tester) async {
    await open(tester, const LeaveCalendarScreen());
    await tester.tap(find.text('All departments'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Finance').last);
    await tester.pumpAndSettle();
    expect(api.requests.last.uri.queryParameters, {'month': '2026-12', 'department_id': '4'});
    await tester.tap(find.byTooltip('Month after'));
    await tester.pumpAndSettle();
    expect(api.requests.last.uri.queryParameters, {'month': '2027-01', 'department_id': '4'});
    expect(find.text('No approved leave this month.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('it fits a narrow phone with large text', (tester) async {
    await open(tester, const LeaveCalendarScreen(), textScale: 2);
    expect(tester.takeException(), isNull);
  });

  testWidgets('My leave links to it only when the server has it', (tester) async {
    await open(tester, const Scaffold(body: LeaveScreen()));
    await tester.tap(find.text('See who is on leave'));
    await tester.pumpAndSettle();
    expect(find.byType(LeaveCalendarScreen), findsOneWidget);

    api.calendar = false;
    await open(tester, const Scaffold(key: ValueKey('old'), body: LeaveScreen(key: ValueKey('old leave'))));
    expect(find.text('See who is on leave'), findsNothing);
  });

  test('leave calendar links stay in the app', () {
    expect(placeForWork('/hr/leave-calendar'), WorkspacePlace.leaveCalendar);
    expect(screenForPlace(WorkspacePlace.leaveCalendar), isA<LeaveCalendarScreen>());
  });
}
