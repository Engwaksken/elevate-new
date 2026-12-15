import 'package:flutter/material.dart';

import '../core/goal_info.dart';
import '../core/logger.dart';
import '../core/theme/app_theme.dart';
import '../screens/goals_screen.dart';
import '../services/api_service.dart';
import '../services/sync_service.dart';
import 'progress_widgets.dart';

/// "My goals" at a glance: average progress, counts and the open goals
/// closest to their target date. Tapping opens the Goals screen. Goals are
/// read live (they are not part of the offline copy), so offline the card
/// only offers the way in.
class GoalsProgressCard extends StatefulWidget {
  const GoalsProgressCard({super.key, this.maxGoals = 2});

  /// How many open goals to list under the summary.
  final int maxGoals;

  @override
  State<GoalsProgressCard> createState() => _GoalsProgressCardState();
}

class _GoalsProgressCardState extends State<GoalsProgressCard> {
  List<GoalInfo>? _goals;
  bool _offline = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      if (!await SyncService.instance.isOnline()) {
        if (mounted) setState(() => _offline = true);
        return;
      }
      final data = await ApiService.instance.goals();
      final raw = data['goals'];
      final goals = raw is List
          ? raw.whereType<Map>().map((g) => GoalInfo(Map<String, dynamic>.from(g))).toList()
          : <GoalInfo>[];
      if (mounted) {
        setState(() {
          _goals = goals;
          _offline = false;
        });
      }
    } catch (error) {
      appLog('Goals card failed to load', error);
      if (mounted) setState(() => _offline = true);
    }
  }

  Future<void> _open() async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const GoalsScreen()));
    // Progress may have changed there.
    if (mounted) _load();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final goals = (_goals ?? const <GoalInfo>[]).where((g) => g.status != 'cancelled').toList();
    final summary = GoalSummary.of(goals);

    final open = goals.where((g) => !g.isCompleted).toList()
      ..sort((a, b) {
        final da = a.targetDate, db = b.targetDate;
        if (da == null && db == null) return b.progressPercent.compareTo(a.progressPercent);
        if (da == null) return 1;
        if (db == null) return -1;
        return da.compareTo(db);
      });

    final String headline;
    final String detail;
    if (_goals == null && !_offline) {
      headline = 'My goals';
      detail = 'Loading your goals…';
    } else if (_offline && _goals == null) {
      headline = 'My goals';
      detail = 'Connect to the internet to see your goal progress.';
    } else if (goals.isEmpty) {
      headline = 'Set your first goal';
      detail = 'Goals unlock your lessons and guide your mentor and AI Career Mentor.';
    } else {
      headline = '${summary.averageProgress.round()}% average progress';
      detail = '${summary.total} goal${summary.total == 1 ? '' : 's'} · '
          '${summary.inProgress} in progress · ${summary.completed} completed';
    }

    return Card(
      child: InkWell(
        onTap: _open,
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.lg),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  ProgressRing(
                    value: goals.isEmpty ? 0 : summary.averageProgress / 100,
                    size: 56,
                    strokeWidth: 7,
                    center: Icon(Icons.flag_rounded, color: scheme.primary),
                    semanticsLabel: 'Average goal progress ${summary.averageProgress.round()} percent',
                  ),
                  const SizedBox(width: AppSpacing.lg),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(headline, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                        const SizedBox(height: AppSpacing.xxs),
                        Text(detail, style: theme.textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant)),
                      ],
                    ),
                  ),
                  const Icon(Icons.chevron_right),
                ],
              ),
              for (final goal in open.take(widget.maxGoals)) ...[
                const SizedBox(height: AppSpacing.md),
                Row(
                  children: [
                    Expanded(
                      child: Text(goal.title, maxLines: 1, overflow: TextOverflow.ellipsis, style: theme.textTheme.bodyMedium),
                    ),
                    const SizedBox(width: AppSpacing.sm),
                    Text('${goal.progressPercent.round()}%',
                        style: theme.textTheme.labelLarge?.copyWith(color: scheme.primary)),
                  ],
                ),
                const SizedBox(height: AppSpacing.xs),
                ProgressBar(value: goal.progressFraction, height: 6, semanticsLabel: '${goal.title} progress'),
                if (goal.trackingLabel != null || goal.dueLabel != null) ...[
                  const SizedBox(height: AppSpacing.xxs),
                  Text(
                    [goal.trackingLabel, goal.dueLabel].whereType<String>().join(' · '),
                    style: theme.textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
                  ),
                ],
              ],
            ],
          ),
        ),
      ),
    );
  }
}
