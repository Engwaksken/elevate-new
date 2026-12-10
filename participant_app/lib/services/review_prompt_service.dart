import 'dart:async';
import 'dart:io' show Platform;

import 'package:flutter/foundation.dart';
import 'package:in_app_review/in_app_review.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Asks for a Google Play rating at a good moment (a lesson finished, a
/// course completed, an assignment handed in), never in a first session and
/// rarely: at least [_minWins] good moments over [_minDaysSinceFirstWin]
/// days, at most once every [_daysBetweenAsks] days, [_maxAsks] times ever.
///
/// Play shows its own rating sheet inside the app and may still decide not
/// to show it (it has its own quota), so this never says anything itself and
/// never blocks the person.
class ReviewPromptService {
  ReviewPromptService._();

  static final ReviewPromptService instance = ReviewPromptService._();

  static const _minWins = 3;
  static const _minDaysSinceFirstWin = 3;
  static const _daysBetweenAsks = 90;
  static const _maxAsks = 3;

  static const _kWins = 'review_prompt.wins';
  static const _kFirstWinAt = 'review_prompt.first_win_at';
  static const _kLastAskedAt = 'review_prompt.last_asked_at';
  static const _kAsks = 'review_prompt.asks';

  bool _asking = false;

  /// Records a good moment and, if the rules allow, asks for a rating a
  /// moment later (so the screen's own "well done" message is seen first).
  /// [big] (a whole course finished) skips the minimum number of moments.
  Future<void> recordWin({bool big = false}) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final now = DateTime.now();
      final wins = (prefs.getInt(_kWins) ?? 0) + 1;
      await prefs.setInt(_kWins, wins);
      final firstWin = DateTime.fromMillisecondsSinceEpoch(
        prefs.getInt(_kFirstWinAt) ?? now.millisecondsSinceEpoch,
      );
      if (!prefs.containsKey(_kFirstWinAt)) {
        await prefs.setInt(_kFirstWinAt, firstWin.millisecondsSinceEpoch);
      }

      if (!shouldAsk(
        now: now,
        wins: wins,
        big: big,
        firstWinAt: firstWin,
        lastAskedAt: prefs.containsKey(_kLastAskedAt)
            ? DateTime.fromMillisecondsSinceEpoch(prefs.getInt(_kLastAskedAt)!)
            : null,
        asks: prefs.getInt(_kAsks) ?? 0,
      )) {
        return;
      }

      if (_asking || kIsWeb || !Platform.isAndroid) return;
      _asking = true;
      unawaited(Future<void>.delayed(const Duration(seconds: 2), () async {
        try {
          final review = InAppReview.instance;
          if (!await review.isAvailable()) return;
          await prefs.setInt(_kLastAskedAt, DateTime.now().millisecondsSinceEpoch);
          await prefs.setInt(_kAsks, (prefs.getInt(_kAsks) ?? 0) + 1);
          await review.requestReview();
        } catch (error) {
          debugPrint('Rating prompt skipped: $error');
        } finally {
          _asking = false;
        }
      }));
    } catch (error) {
      // A rating prompt must never break the action that triggered it.
      debugPrint('Rating prompt skipped: $error');
    }
  }

  /// The rules on their own, so they can be tested.
  @visibleForTesting
  static bool shouldAsk({
    required DateTime now,
    required int wins,
    required bool big,
    required DateTime firstWinAt,
    required DateTime? lastAskedAt,
    required int asks,
  }) {
    if (asks >= _maxAsks) return false;
    if (lastAskedAt != null && now.difference(lastAskedAt).inDays < _daysBetweenAsks) return false;
    if (now.difference(firstWinAt).inDays < _minDaysSinceFirstWin) return false;
    return big || wins >= _minWins;
  }
}
