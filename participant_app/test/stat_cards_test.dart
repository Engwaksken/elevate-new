import 'package:elevateher360_participant/core/theme/app_theme.dart';
import 'package:elevateher360_participant/screens/progress_screen.dart';
import 'package:elevateher360_participant/widgets/progress_widgets.dart';
import 'package:elevateher360_participant/widgets/state_views.dart';
import 'package:elevateher360_participant/workspace/meal_screens.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';

const _metrics = [
  Metric('Participants reached', '12,480'),
  Metric('Enrolments', '3,215', '1,904 completed'),
  Metric('Attendance rate', '81.5%', '1,630 of 2,000 expected', PillTone.success),
  Metric('Completion rate', '59.2%', 'Of learners enrolled', PillTone.warning),
  Metric('Dropout rate', '31%', 'Withdrawn or cancelled', PillTone.danger),
  Metric('Income reported', 'UGX 1,212,500,000', 'By verified participants'),
  Metric('Indicators on track', '12 / 18', '6 behind'),
];

const _strip = StatStrip(
  semanticsLabel: '7 of 12 submitted, 2 overdue, 5 graded',
  items: [
    StatStripItem(icon: Icons.task_alt, value: '7/12', label: 'Submitted'),
    StatStripItem(icon: Icons.event_busy_outlined, value: '2', label: 'Overdue', tone: PillTone.danger),
    StatStripItem(icon: Icons.grade_outlined, value: '5', label: 'Graded'),
  ],
);

Future<void> _pump(WidgetTester tester, Widget child, {double width = 360, double scale = 1, bool dark = false}) async {
  tester.view.physicalSize = Size(width, 3200);
  tester.view.devicePixelRatio = 1;
  tester.platformDispatcher.textScaleFactorTestValue = scale;
  addTearDown(tester.view.reset);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
  await tester.pumpWidget(MaterialApp(
    theme: dark ? AppTheme.dark() : AppTheme.light(),
    home: Scaffold(body: SingleChildScrollView(padding: const EdgeInsets.all(AppSpacing.page), child: child)),
  ));
}

double _contrast(Color a, Color b) {
  final (x, y) = (a.computeLuminance() + 0.05, b.computeLuminance() + 0.05);
  return x > y ? x / y : y / x;
}

void main() {
  for (final dark in [false, true]) {
    for (final width in [320.0, 360.0, 800.0]) {
      for (final scale in [1.0, 2.0]) {
        testWidgets('cards fit at ${width}px, ${scale}x text, ${dark ? 'dark' : 'light'}', (tester) async {
          await _pump(tester, const Column(children: [_strip, MetricGrid(metrics: _metrics)]), width: width, scale: scale, dark: dark);
          expect(tester.takeException(), isNull);
          expect(find.byType(StatCard), findsNWidgets(_metrics.length));
        });
      }
    }

    testWidgets('text and icons keep their contrast, ${dark ? 'dark' : 'light'}', (tester) async {
      await _pump(tester, const SizedBox(), dark: dark);
      final context = tester.element(find.byType(Scaffold));
      final theme = Theme.of(context);
      for (final accent in StatAccent.values) {
        for (final tone in [null, PillTone.success, PillTone.warning, PillTone.danger]) {
          final c = StatColors.of(context, accent: accent, tone: tone);
          // Strongest background behind text: the wash plus both corner circles.
          var bg = Color.alphaBlend(c.wash.withValues(alpha: 0.14), theme.cardTheme.color!);
          for (var i = 0; i < 2; i++) {
            bg = Color.alphaBlend(c.wash.withValues(alpha: dark ? 0.08 : 0.12), bg);
          }
          for (final text in [c.ink, theme.colorScheme.onSurface, theme.colorScheme.onSurfaceVariant]) {
            expect(_contrast(text, bg), greaterThanOrEqualTo(4.5), reason: '$accent $tone text $text');
          }
          expect(_contrast(c.onFill, c.fill), greaterThanOrEqualTo(3), reason: '$accent $tone icon');
        }
      }
    });
  }

  testWidgets('cards in a row share one height and a lone last card fills the row', (tester) async {
    await _pump(tester, const MetricGrid(metrics: _metrics), width: 320);
    final cards = find.byType(StatCard);
    expect(tester.getTopLeft(cards.at(0)).dy, tester.getTopLeft(cards.at(1)).dy);
    expect(tester.getSize(cards.at(0)).height, tester.getSize(cards.at(1)).height);
    expect(tester.getSize(cards.last).width, 320 - 2 * AppSpacing.page);
  });

  testWidgets('a state is shown by a sign as well as colour', (tester) async {
    await _pump(tester, const MetricGrid(metrics: _metrics));
    expect(find.byIcon(Icons.check_circle), findsOneWidget);
    expect(find.byIcon(Icons.warning_rounded), findsOneWidget);
    expect(find.byIcon(Icons.error), findsOneWidget);
  });

  testWidgets('screen readers get one label per card, and a button when it opens something', (tester) async {
    final handle = tester.ensureSemantics();
    var taps = 0;
    await _pump(
      tester,
      Column(children: [
        _strip,
        const MetricGrid(metrics: [Metric('Enrolments', '3,215', '1,904 completed')]),
        StatCard(icon: Icons.work_outline, value: '4', label: 'Jobs', caption: 'Open', compact: true, onTap: () => taps++),
      ]),
    );
    expect(find.bySemanticsLabel('7 of 12 submitted, 2 overdue, 5 graded'), findsOneWidget);
    expect(find.bySemanticsLabel('Enrolments: 3,215. 1,904 completed'), findsOneWidget);
    final data = tester.getSemantics(find.bySemanticsLabel('Jobs, 4, Open')).getSemanticsData();
    expect(data.flagsCollection.isButton, isTrue);
    expect(data.hasAction(SemanticsAction.tap), isTrue);

    expect(tester.getSize(find.byType(StatCard).last).height, greaterThanOrEqualTo(AppSpacing.minTouchTarget));
    await tester.tap(find.text('Jobs'));
    expect(taps, 1);
    handle.dispose();
  });

  testWidgets('overdue is only marked as a problem when something is overdue', (tester) async {
    for (final overdue in [0, 2]) {
      await _pump(tester, SizedBox(height: 3000, child: ProgressView(data: ProgressData({'summary': {'courses_enrolled': 1, 'lessons_total': 4, 'assignments_overdue': overdue}}))));
      await tester.scrollUntilVisible(find.text('Overdue'), 200, scrollable: find.byType(Scrollable).last);
      final card = tester.widget<StatCard>(find.ancestor(of: find.text('Overdue'), matching: find.byType(StatCard)));
      expect(card.tone, overdue > 0 ? PillTone.danger : null);
    }
  });
}
