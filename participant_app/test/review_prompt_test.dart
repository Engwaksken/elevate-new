import 'package:flutter_test/flutter_test.dart';
import 'package:elevateher360_participant/services/review_prompt_service.dart';

void main() {
  final now = DateTime(2026, 12, 10, 12);
  bool ask({int wins = 3, bool big = false, int daysSinceFirst = 5, int? daysSinceAsked, int asks = 0}) =>
      ReviewPromptService.shouldAsk(
        now: now,
        wins: wins,
        big: big,
        firstWinAt: now.subtract(Duration(days: daysSinceFirst)),
        lastAskedAt: daysSinceAsked == null ? null : now.subtract(Duration(days: daysSinceAsked)),
        asks: asks,
      );

  test('asks after three good moments over a few days', () {
    expect(ask(), isTrue);
    expect(ask(wins: 2), isFalse);
  });

  test('never in the first days of use, even for a finished course', () {
    expect(ask(daysSinceFirst: 1), isFalse);
    expect(ask(daysSinceFirst: 1, big: true), isFalse);
  });

  test('a finished course is enough on its own', () {
    expect(ask(wins: 1, big: true), isTrue);
  });

  test('at most once every 90 days and three times ever', () {
    expect(ask(daysSinceAsked: 30), isFalse);
    expect(ask(daysSinceAsked: 91), isTrue);
    expect(ask(asks: 3, daysSinceAsked: 400), isFalse);
  });
}
