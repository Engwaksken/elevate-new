import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import 'decorations.dart';

/// Branded card asking a participant to set her first goal before she starts
/// her course lessons. Returns true for "Set my first goal", false for the
/// secondary action ("Sign out" when [mandatory], otherwise "Not now").
Future<bool> showFirstGoalPrompt(
  BuildContext context, {
  required bool mandatory,
  bool reminder = false,
}) async {
  final result = await showGeneralDialog<bool>(
    context: context,
    barrierDismissible: !mandatory,
    barrierLabel: 'Set your first goal',
    barrierColor: Colors.black.withValues(alpha: 0.55),
    transitionDuration: const Duration(milliseconds: 260),
    pageBuilder: (dialogContext, _, __) => PopScope(
      canPop: !mandatory,
      child: _FirstGoalPrompt(mandatory: mandatory, reminder: reminder),
    ),
    transitionBuilder: (_, animation, __, child) {
      final curved = CurvedAnimation(parent: animation, curve: Curves.easeOutCubic);
      return FadeTransition(
        opacity: curved,
        child: ScaleTransition(scale: Tween(begin: 0.92, end: 1.0).animate(curved), child: child),
      );
    },
  );
  return result ?? false;
}

class _FirstGoalPrompt extends StatelessWidget {
  const _FirstGoalPrompt({required this.mandatory, required this.reminder});

  final bool mandatory;
  final bool reminder;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final brand = BrandColors.of(context);

    return SafeArea(
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 420),
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.xl),
            child: Material(
              color: theme.brightness == Brightness.dark ? scheme.surfaceContainer : scheme.surfaceContainerLowest,
              borderRadius: BorderRadius.circular(AppRadius.xl),
              clipBehavior: Clip.antiAlias,
              elevation: 0,
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    GradientHeader(
                      borderRadius: BorderRadius.zero,
                      seed: 3,
                      padding: const EdgeInsets.fromLTRB(AppSpacing.xl, AppSpacing.xxl, AppSpacing.xl, AppSpacing.xl),
                      child: Column(
                        children: [
                          Container(
                            width: 76,
                            height: 76,
                            decoration: BoxDecoration(
                              shape: BoxShape.circle,
                              color: Colors.white.withValues(alpha: 0.16),
                              border: Border.all(color: Colors.white.withValues(alpha: 0.45), width: 2),
                            ),
                            child: Icon(Icons.flag_rounded, size: 38, color: brand.onHeader),
                          ),
                          const SizedBox(height: AppSpacing.lg),
                          Text(
                            reminder ? 'One more step' : 'Set your first goal',
                            textAlign: TextAlign.center,
                            style: theme.textTheme.headlineSmall?.copyWith(color: brand.onHeader),
                          ),
                          const SizedBox(height: AppSpacing.sm),
                          Text(
                            reminder
                                ? "You haven't added a goal yet. Add one to unlock your course lessons."
                                : 'Tell us what you want to achieve. It unlocks your course lessons and shapes the support you get.',
                            textAlign: TextAlign.center,
                            style: theme.textTheme.bodyMedium?.copyWith(
                              color: brand.onHeader.withValues(alpha: 0.9),
                            ),
                          ),
                        ],
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.fromLTRB(AppSpacing.xl, AppSpacing.xl, AppSpacing.xl, AppSpacing.sm),
                      child: Column(
                        children: const [
                          _Benefit(
                            icon: Icons.school_outlined,
                            title: 'Unlock your lessons',
                            text: 'Course lessons open once your goal is set.',
                          ),
                          _Benefit(
                            icon: Icons.auto_awesome_outlined,
                            title: 'Guidance made for you',
                            text: 'Your mentor and the AI Career Mentor build on it.',
                          ),
                          _Benefit(
                            icon: Icons.insights_outlined,
                            title: 'See your progress',
                            text: 'Link a course and progress updates on its own.',
                          ),
                        ],
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.fromLTRB(AppSpacing.xl, AppSpacing.sm, AppSpacing.xl, AppSpacing.lg),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          FilledButton.icon(
                            onPressed: () => Navigator.of(context).pop(true),
                            icon: const Icon(Icons.arrow_forward_rounded),
                            label: const Text('Set my first goal'),
                            style: FilledButton.styleFrom(
                              minimumSize: const Size.fromHeight(52),
                              textStyle: theme.textTheme.titleMedium,
                            ),
                          ),
                          const SizedBox(height: AppSpacing.xs),
                          Text(
                            'Takes less than a minute',
                            textAlign: TextAlign.center,
                            style: theme.textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant),
                          ),
                          const SizedBox(height: AppSpacing.xs),
                          TextButton(
                            onPressed: () => Navigator.of(context).pop(false),
                            style: TextButton.styleFrom(foregroundColor: scheme.onSurfaceVariant),
                            child: Text(mandatory ? 'Sign out' : 'Not now'),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Benefit extends StatelessWidget {
  const _Benefit({required this.icon, required this.title, required this.text});

  final IconData icon;
  final String title;
  final String text;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
              color: scheme.primaryContainer,
              borderRadius: BorderRadius.circular(AppRadius.md),
            ),
            child: Icon(icon, size: 22, color: scheme.onPrimaryContainer),
          ),
          const SizedBox(width: AppSpacing.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                const SizedBox(height: AppSpacing.xxs),
                Text(text, style: theme.textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
