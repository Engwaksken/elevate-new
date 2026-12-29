import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import 'progress_widgets.dart';
import 'state_views.dart';

/// Decorative accent of a statistics card. Accents only tell neighbouring
/// cards apart (the icon and label carry the meaning); good / warning / bad
/// is always a [PillTone] instead.
///
/// The four hues were checked as a set on the light and dark card surfaces:
/// neighbours stay distinguishable with colour blindness and every fill is at
/// least 3:1 against the card.
enum StatAccent {
  orange,
  plum,
  gold,
  rose;

  /// Accent for the card at [index] in a grid.
  static StatAccent at(int index) => values[index % values.length];
}

/// Colours of one statistics card, resolved for the current theme.
@immutable
class StatColors {
  const StatColors({
    required this.fill,
    required this.onFill,
    required this.wash,
    required this.ink,
    required this.toned,
  });

  /// Icon tile and progress fill.
  final Color fill;
  final Color onFill;

  /// Brighter step of [fill], drawn faintly behind the card's content.
  final Color wash;

  /// Colour of the figure itself.
  final Color ink;

  /// True for success / warning / danger, which get a stronger wash.
  final bool toned;

  static bool isSemantic(PillTone? tone) =>
      tone == PillTone.success || tone == PillTone.warning || tone == PillTone.danger;

  static StatColors of(BuildContext context, {StatAccent accent = StatAccent.orange, PillTone? tone}) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final dark = theme.brightness == Brightness.dark;

    if (isSemantic(tone)) {
      return StatColors(
        fill: switch (tone!) {
          PillTone.success => dark ? const Color(0xFF6FCF97) : const Color(0xFF1B7A43),
          PillTone.warning => dark ? const Color(0xFFF2C14E) : const Color(0xFF8A5A00),
          _ => dark ? const Color(0xFFFF7A6E) : scheme.error,
        },
        onFill: dark ? AppColors.ink : Colors.white,
        wash: switch (tone) {
          PillTone.success => const Color(0xFF2EBD6B),
          PillTone.warning => const Color(0xFFFFB300),
          _ => const Color(0xFFFF5449),
        },
        ink: StatusPill.colors(context, tone).$2,
        toned: true,
      );
    }

    return StatColors(
      fill: switch (accent) {
        StatAccent.orange => dark ? const Color(0xFFEC6A2A) : const Color(0xFFD64A0B),
        StatAccent.plum => dark ? const Color(0xFFB06AC4) : const Color(0xFF8E3A86),
        StatAccent.gold => dark ? const Color(0xFFB98418) : const Color(0xFFA66300),
        StatAccent.rose => dark ? const Color(0xFFE5568C) : AppColors.rose,
      },
      onFill: dark ? AppColors.ink : Colors.white,
      wash: switch (accent) {
        StatAccent.orange => AppColors.orange,
        StatAccent.plum => const Color(0xFFB65FD0),
        StatAccent.gold => const Color(0xFFFFB020),
        StatAccent.rose => const Color(0xFFF0468A),
      },
      ink: scheme.onSurface,
      toned: false,
    );
  }
}

/// The shared look of every statistics card: a card with a faint wash of its
/// accent and one soft shape in the corner. Pass [onTap] to make it a button.
class StatSurface extends StatelessWidget {
  const StatSurface({super.key, required this.colors, required this.child, this.onTap, this.corner = true});

  final StatColors colors;
  final Widget child;
  final VoidCallback? onTap;

  /// The soft shape in the corner; off where content reaches into it.
  final bool corner;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final dark = theme.brightness == Brightness.dark;
    final base = theme.cardTheme.color ?? theme.colorScheme.surfaceContainerLowest;
    Color wash(double alpha) => Color.alphaBlend(colors.wash.withValues(alpha: alpha), base);

    final content = CustomPaint(
      painter: corner ? _CornerPainter(colors.wash.withValues(alpha: dark ? 0.08 : 0.12)) : null,
      child: child,
    );

    return Card(
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.lg),
        side: BorderSide(color: wash(colors.toned ? 0.45 : (dark ? 0.30 : 0.20))),
      ),
      child: Ink(
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: colors.toned ? [wash(0.14), wash(0.08)] : [wash(dark ? 0.12 : 0.09), wash(0.02)],
          ),
        ),
        child: onTap == null ? content : InkWell(onTap: onTap, child: content),
      ),
    );
  }
}

/// Two overlapping circles cut off by the top right corner.
class _CornerPainter extends CustomPainter {
  const _CornerPainter(this.color);

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()..color = color;
    canvas.drawCircle(Offset(size.width - 6, 2), 44, paint);
    canvas.drawCircle(Offset(size.width + 2, -4), 26, paint);
  }

  @override
  bool shouldRepaint(_CornerPainter old) => old.color != color;
}

/// Rounded icon tile. A semantic [tone] adds a small tick or warning sign, so
/// the state never depends on colour alone.
class StatIcon extends StatelessWidget {
  const StatIcon({super.key, required this.icon, required this.colors, this.tone, this.size = 28});

  final IconData icon;
  final StatColors colors;
  final PillTone? tone;
  final double size;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final tile = Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: colors.fill,
        borderRadius: BorderRadius.circular(size * 0.33),
      ),
      child: Icon(icon, size: size * 0.56, color: colors.onFill),
    );
    final sign = switch (tone) {
      PillTone.success => Icons.check_circle,
      PillTone.warning => Icons.warning_rounded,
      PillTone.danger => Icons.error,
      _ => null,
    };
    if (sign == null) return tile;

    return Stack(
      clipBehavior: Clip.none,
      children: [
        tile,
        Positioned(
          right: -4,
          bottom: -4,
          child: Container(
            padding: const EdgeInsets.all(1),
            decoration: BoxDecoration(color: scheme.surfaceContainerLowest, shape: BoxShape.circle),
            child: Icon(sign, size: 12, color: colors.fill),
          ),
        ),
      ],
    );
  }
}

/// One statistic: icon, figure, label and an optional caption / progress bar.
/// Used for every statistics grid, in the participant app and the workspace.
class StatCard extends StatelessWidget {
  const StatCard({
    super.key,
    required this.icon,
    required this.value,
    required this.label,
    this.caption,
    this.progress,
    this.tint,
    this.onTap,
    this.compact = false,
    this.accent = StatAccent.orange,
    this.tone,
    this.semanticsLabel,
  });

  final IconData icon;
  final String value;
  final String label;
  final String? caption;

  /// Optional 0..1 bar under the label.
  final double? progress;

  /// Overrides the icon tile's colour; prefer [accent] or [tone].
  final Color? tint;
  final VoidCallback? onTap;

  /// Puts the value beside the icon instead of below it, for dense grids
  /// such as the dashboard's "At a glance".
  final bool compact;

  /// Decorative colour; ignored when [tone] is success, warning or danger.
  final StatAccent accent;

  /// Success / warning / danger colours plus a matching sign on the icon.
  final PillTone? tone;

  /// Replaces the default "label, value, caption" for screen readers.
  final String? semanticsLabel;

  /// Values longer than this ("UGX 12,500,000") go under the icon and wrap,
  /// rather than being shrunk to fit beside it.
  static const _longValue = 9;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    var colors = StatColors.of(context, accent: accent, tone: tone);
    if (tint != null && !colors.toned) {
      colors = StatColors(fill: tint!, onFill: scheme.onPrimaryContainer, wash: tint!, ink: colors.ink, toned: false);
    }

    final long = value.length > _longValue;
    final figureStyle = theme.textTheme.headlineSmall?.copyWith(
      fontSize: long ? 16 : 20,
      height: 1.15,
      fontWeight: FontWeight.w700,
      letterSpacing: -0.3,
      color: colors.ink,
    );
    final tile = StatIcon(icon: icon, colors: colors, tone: tone);
    final figure = long
        ? Text(value, style: figureStyle)
        : FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: Text(value, style: figureStyle, maxLines: 1),
          );

    final content = Padding(
      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          if (compact && !long)
            Row(
              children: [
                tile,
                const SizedBox(width: AppSpacing.sm),
                Expanded(child: figure),
              ],
            )
          else ...[
            tile,
            const SizedBox(height: 6),
            figure,
          ],
          const SizedBox(height: AppSpacing.xs),
          Text(
            label,
            style: theme.textTheme.titleSmall?.copyWith(fontSize: 13, color: scheme.onSurface, height: 1.2),
          ),
          if (caption != null) ...[
            const SizedBox(height: AppSpacing.xxs),
            Text(
              caption!,
              style: theme.textTheme.bodySmall?.copyWith(fontSize: 11.5, height: 1.25, color: scheme.onSurfaceVariant),
            ),
          ],
          if (progress != null) ...[
            const SizedBox(height: 6),
            ProgressBar(
              value: progress!,
              height: 5,
              color: colors.fill,
              trackColor: colors.fill.withValues(alpha: 0.2),
            ),
          ],
        ],
      ),
    );

    return Semantics(
      button: onTap != null,
      // excludeSemantics hides the InkWell's own tap, so screen readers need it here.
      onTap: onTap,
      label: semanticsLabel ?? [label, value, if (caption != null) caption].join(', '),
      excludeSemantics: true,
      child: StatSurface(colors: colors, onTap: onTap, child: content),
    );
  }
}

/// One figure in a [StatStrip].
class StatStripItem {
  const StatStripItem({
    required this.icon,
    required this.value,
    required this.label,
    this.accent = StatAccent.orange,
    this.tone,
  });

  final IconData icon;
  final String value;
  final String label;
  final StatAccent accent;
  final PillTone? tone;
}

/// Two to four small figures side by side in one card, for page headers.
/// Becomes a list at large text sizes so labels never break mid-word.
class StatStrip extends StatelessWidget {
  const StatStrip({super.key, required this.items, required this.semanticsLabel});

  final List<StatStripItem> items;
  final String semanticsLabel;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final stacked = MediaQuery.textScalerOf(context).scale(1) > 1.4;

    Widget cell(StatStripItem item) {
      final colors = StatColors.of(context, accent: item.accent, tone: item.tone);
      final tile = StatIcon(icon: item.icon, colors: colors, tone: item.tone, size: 26);
      final figure = Text(
        item.value,
        maxLines: 1,
        style: theme.textTheme.titleLarge?.copyWith(fontSize: 18, fontWeight: FontWeight.w700, height: 1.15, color: colors.ink),
      );
      final label = Text(
        item.label,
        textAlign: stacked ? TextAlign.start : TextAlign.center,
        style: theme.textTheme.labelMedium?.copyWith(color: scheme.onSurfaceVariant),
      );
      if (stacked) {
        return Padding(
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg, vertical: AppSpacing.sm),
          child: Row(children: [
            tile,
            const SizedBox(width: AppSpacing.md),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [figure, label])),
          ]),
        );
      }
      return Expanded(
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.xs),
          child: Column(children: [
            tile,
            const SizedBox(height: 6),
            FittedBox(fit: BoxFit.scaleDown, child: figure),
            const SizedBox(height: AppSpacing.xxs),
            label,
          ]),
        ),
      );
    }

    final cells = [for (final item in items) cell(item)];
    return Semantics(
      container: true,
      label: semanticsLabel,
      excludeSemantics: true,
      child: StatSurface(
        colors: StatColors.of(context),
        corner: false,
        child: Padding(
          padding: EdgeInsets.symmetric(vertical: stacked ? AppSpacing.sm : 10),
          child: stacked
              ? Column(children: cells)
              : IntrinsicHeight(
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (var i = 0; i < cells.length; i++) ...[
                        if (i > 0) VerticalDivider(width: 1, indent: 6, endIndent: 6, color: scheme.outlineVariant),
                        cells[i],
                      ],
                    ],
                  ),
                ),
        ),
      ),
    );
  }
}
