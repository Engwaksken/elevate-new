import 'package:elevateher360_participant/core/assignment_info.dart';
import 'package:elevateher360_participant/core/theme/app_theme.dart';
import 'package:elevateher360_participant/screens/assignments_screen.dart';
import 'package:elevateher360_participant/screens/jobs_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

Widget _app(Widget child) => MaterialApp(
      theme: AppTheme.light(),
      home: Scaffold(body: SingleChildScrollView(child: child)),
    );

void main() {
  testWidgets('assignment cards show title and due date, details on tap', (tester) async {
    final a = AssignmentInfo({
      'id': 3,
      'title': 'Brand flyer',
      'type': 'assignment',
      'due_at': DateTime.now().add(const Duration(days: 3)).toIso8601String(),
      'can_submit': true,
    });
    await tester.pumpWidget(_app(AssignmentCard(assignment: a, onSubmit: () {}, onRequestExtension: () {})));
    expect(find.text('Brand flyer'), findsOneWidget);
    expect(find.text('Submit work'), findsNothing);

    await tester.tap(find.text('Brand flyer'));
    await tester.pumpAndSettle();
    expect(find.text('Submit work'), findsOneWidget);

    await tester.tap(find.text('Brand flyer'));
    await tester.pumpAndSettle();
    expect(find.text('Submit work'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('job cards save without opening and show actions on tap', (tester) async {
    var saved = 0;
    var details = 0;
    await tester.pumpWidget(_app(JobCard(
      job: const {'id': 9, 'title': 'Marketing intern', 'application_deadline': '2027-01-20', 'description': 'Help run campaigns.'},
      title: 'Marketing intern',
      meta: 'Acme · Gulu',
      saved: false,
      onToggleSaved: () => saved++,
      onDetails: () => details++,
    )));
    expect(find.text('Full details'), findsNothing);

    await tester.tap(find.byTooltip('Save Marketing intern'));
    await tester.pumpAndSettle();
    expect(saved, 1);
    expect(find.text('Full details'), findsNothing);

    await tester.tap(find.text('Marketing intern'));
    await tester.pumpAndSettle();
    expect(find.text('Help run campaigns.'), findsOneWidget);
    await tester.tap(find.text('Full details'));
    expect(details, 1);
  });
}
