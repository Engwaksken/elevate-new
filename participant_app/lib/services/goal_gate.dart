import 'package:flutter/material.dart';

import '../core/logger.dart';
import '../screens/goals_screen.dart';
import '../widgets/feedback.dart';
import '../widgets/first_goal_prompt.dart';
import 'api_service.dart';
import 'sync_service.dart';

/// Participants must set at least one goal before they start course lessons.
///
/// The server enforces it (lesson endpoints answer 403 `GOAL_REQUIRED`); this
/// asks for the goal up front: right after sign-in, and before a lesson opens.
abstract final class GoalGate {
  /// Set once the server has confirmed a goal, so later lesson taps skip the call.
  static bool _confirmed = false;

  /// Forget the answer on sign-out (the next account may have no goal).
  static void reset() => _confirmed = false;

  /// Returns true when the participant may open lessons. When they have no
  /// goal, explains why and opens Goals; returns true only once one is saved.
  static Future<bool> ensure(BuildContext context) async {
    if (_confirmed) return true;

    // Offline the answer can't be checked; the server still refuses lesson
    // requests until a goal exists, so this is never a way around it.
    if (!await SyncService.instance.isOnline()) return true;

    bool required;
    try {
      required = await _goalRequired();
    } catch (error) {
      appLog('Goal check failed', error);
      return true;
    }
    if (!required) return _confirmed = true;
    if (!context.mounted) return false;

    final setNow = await showFirstGoalPrompt(context, mandatory: false);
    if (!setNow || !context.mounted) return false;

    await _openGoalForm(context);

    try {
      required = await _goalRequired();
    } catch (error) {
      appLog('Goal re-check failed', error);
      return false;
    }
    if (!required) return _confirmed = true;

    if (context.mounted) {
      showAppSnackBar(context, 'Add a goal to start your course lessons.');
    }
    return false;
  }

  /// Mandatory version, used when the app opens after sign-in: the prompt
  /// can't be dismissed, and it keeps coming back until a goal is saved.
  /// The only other way out is [onSignOut].
  static Future<void> require(
    BuildContext context, {
    required Future<void> Function() onSignOut,
  }) async {
    if (_confirmed || !await SyncService.instance.isOnline()) return;

    var first = true;
    while (context.mounted) {
      bool required;
      try {
        required = await _goalRequired();
      } catch (error) {
        appLog('Goal check failed', error);
        return;
      }
      if (!required) {
        _confirmed = true;
        if (!first && context.mounted) {
          showAppSnackBar(context, 'Goal saved. You can now start your course lessons.');
        }
        return;
      }
      if (!context.mounted) return;

      final setGoal = await showFirstGoalPrompt(context, mandatory: true, reminder: !first);
      if (!context.mounted) return;
      if (!setGoal) {
        await onSignOut();
        return;
      }

      await _openGoalForm(context);
      first = false;
    }
  }

  /// Goals, with the "add a goal" form already open; closes itself once saved.
  static Future<void> _openGoalForm(BuildContext context) => Navigator.of(context).push(
        MaterialPageRoute(builder: (_) => const GoalsScreen(firstGoal: true)),
      );

  static Future<bool> _goalRequired() async {
    final data = await ApiService.instance.goals();
    final flag = data['goal_required'];
    if (flag is bool) return flag;

    // Older servers: no flag, so count goals that are not cancelled.
    final goals = data['goals'];
    if (goals is! List) return false;
    return !goals.any((g) => g is Map && g['status']?.toString() != 'cancelled');
  }
}
