import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';

/// Soft organic blobs drawn with bezier curves. Purely decorative: wrap in
/// [ExcludeSemantics] (the widgets below already do).
class SoftBlobsPainter extends CustomPainter {
  const SoftBlobsPainter({
    required this.colors,
    this.opacity = 0.35,
    this.seed = 0,
  });

  final List<Color> colors;
  final double opacity;

  /// Varies the arrangement between screens.
  final int seed;

  @override
  void paint(Canvas canvas, Size size) {
    if (size.isEmpty || colors.isEmpty) return;
    final w = size.width;
    final h = size.height;

    final specs = <(Offset, double, int)>[
      (Offset(w * (seed.isEven ? 0.92 : 0.08), h * 0.08), math.max(w, h) * 0.34, 0),
      (Offset(w * (seed.isEven ? 0.06 : 0.94), h * 0.92), math.max(w, h) * 0.28, 1),
      (Offset(w * 0.62, h * 0.55), math.min(w, h) * 0.18, 2),
    ];

    for (final (center, radius, index) in specs) {
      final paint = Paint()
        ..color = colors[index % colors.length].withValues(alpha: opacity)
        ..style = PaintingStyle.fill;
      canvas.drawPath(_blob(center, radius, index + seed), paint);
    }
  }

  /// A rounded, slightly irregular closed shape around [c].
  static Path _blob(Offset c, double r, int variant) {
    const points = 6;
    final radii = List.generate(points, (i) {
      final wobble = math.sin((i + 1) * (variant + 2) * 1.7) * 0.18;
      return r * (1 + wobble);
    });
    final pts = List.generate(points, (i) {
      final a = (math.pi * 2 / points) * i + variant * 0.4;
      return c + Offset(math.cos(a) * radii[i], math.sin(a) * radii[i]);
    });

    final path = Path();
    for (var i = 0; i < points; i++) {
      final p0 = pts[i];
      final p1 = pts[(i + 1) % points];
      final mid = Offset((p0.dx + p1.dx) / 2, (p0.dy + p1.dy) / 2);
      if (i == 0) {
        final prev = pts[points - 1];
        path.moveTo((prev.dx + p0.dx) / 2, (prev.dy + p0.dy) / 2);
      }
      path.quadraticBezierTo(p0.dx, p0.dy, mid.dx, mid.dy);
    }
    path.close();
    return path;
  }

  @override
  bool shouldRepaint(SoftBlobsPainter old) =>
      old.colors != colors || old.opacity != opacity || old.seed != seed;
}

/// Light line graphics for page backgrounds: a dot grid at the top right
/// and concentric arcs rising from the opposite bottom corner. Drawn faintly
/// so text on top stays fully readable.
class LinePatternPainter extends CustomPainter {
  const LinePatternPainter({required this.color, this.opacity = 0.07, this.seed = 0});

  final Color color;
  final double opacity;
  final int seed;

  @override
  void paint(Canvas canvas, Size size) {
    if (size.isEmpty) return;
    final w = size.width;
    final h = size.height;
    final mirror = seed.isOdd;
    double x(double v) => mirror ? w - v : v;

    // Dot grid, top corner, fading out away from the edge.
    final dot = Paint()..style = PaintingStyle.fill;
    const gap = 18.0;
    for (var row = 0; row < 6; row++) {
      for (var col = 0; col < 5; col++) {
        final fade = 1 - (row + col) / 10;
        if (fade <= 0) continue;
        dot.color = color.withValues(alpha: opacity * 1.6 * fade);
        // Always on the right: headings are left-aligned, so dots never sit behind text.
        canvas.drawCircle(Offset(w - 20 - col * gap, 96 + row * gap), 2.0, dot);
      }
    }

    // Concentric arcs, opposite bottom corner.
    final arc = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.2;
    final centre = Offset(x(0), h);
    final base = math.min(w, h) * 0.22;
    for (var i = 0; i < 4; i++) {
      arc.color = color.withValues(alpha: opacity * (1 - i * 0.18));
      canvas.drawCircle(centre, base + i * 22, arc);
    }

    // One soft wave across the middle-right.
    final wave = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.4
      ..color = color.withValues(alpha: opacity * 0.8);
    final y = h * 0.42;
    final path = Path()..moveTo(x(w * 0.55), y);
    path.cubicTo(x(w * 0.70), y - 28, x(w * 0.82), y + 28, x(w + 4), y - 6);
    canvas.drawPath(path, wave);
  }

  @override
  bool shouldRepaint(LinePatternPainter old) =>
      old.color != color || old.opacity != opacity || old.seed != seed;
}

/// Gives every full page the [SoftBackground]: wraps the platform's own page
/// transition, so scaffolds can stay transparent and still move with their page.
class BackgroundPageTransitionsBuilder extends PageTransitionsBuilder {
  const BackgroundPageTransitionsBuilder(this.inner);

  final PageTransitionsBuilder inner;

  @override
  DelegatedTransitionBuilder? get delegatedTransition => inner.delegatedTransition;

  @override
  Duration get transitionDuration => inner.transitionDuration;

  @override
  Duration get reverseTransitionDuration => inner.reverseTransitionDuration;

  @override
  Widget buildTransitions<T>(
    PageRoute<T> route,
    BuildContext context,
    Animation<double> animation,
    Animation<double> secondaryAnimation,
    Widget child,
  ) {
    final page = route.opaque
        ? SoftBackground(seed: route.hashCode % 4, child: child)
        : child;
    return inner.buildTransitions(route, context, animation, secondaryAnimation, page);
  }
}

/// Warm brand gradient with soft blobs and a gentle curved bottom edge.
/// Text placed in [child] should use [BrandColors.onHeader].
class GradientHeader extends StatelessWidget {
  const GradientHeader({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(AppSpacing.xl),
    this.borderRadius = const BorderRadius.all(Radius.circular(AppRadius.xl)),
    this.seed = 0,
  });

  final Widget child;
  final EdgeInsetsGeometry padding;
  final BorderRadius borderRadius;
  final int seed;

  @override
  Widget build(BuildContext context) {
    final brand = BrandColors.of(context);

    return ClipRRect(
      borderRadius: borderRadius,
      child: DecoratedBox(
        decoration: BoxDecoration(
          gradient: LinearGradient(
            colors: brand.headerGradient,
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
          ),
        ),
        child: Stack(
          children: [
            Positioned.fill(
              child: ExcludeSemantics(
                child: CustomPaint(
                  painter: SoftBlobsPainter(
                    colors: [brand.blobA, brand.blobB, brand.blobA],
                    opacity: 0.22,
                    seed: seed,
                  ),
                ),
              ),
            ),
            Padding(padding: padding, child: child),
          ],
        ),
      ),
    );
  }
}

/// Very soft page background: a cream wash with faint blobs in the
/// corners, behind scrolling content.
class SoftBackground extends StatelessWidget {
  const SoftBackground({super.key, required this.child, this.seed = 0});

  final Widget child;
  final int seed;

  @override
  Widget build(BuildContext context) {
    final brand = BrandColors.of(context);
    final dark = Theme.of(context).brightness == Brightness.dark;

    return DecoratedBox(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: brand.pageGradient,
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
        ),
      ),
      child: Stack(
        children: [
          Positioned.fill(
            child: ExcludeSemantics(
              child: RepaintBoundary(
                child: CustomPaint(
                  painter: SoftBlobsPainter(
                    colors: [brand.blobC, brand.blobB, brand.blobC],
                    opacity: dark ? 0.25 : 0.55,
                    seed: seed,
                  ),
                  foregroundPainter: LinePatternPainter(
                    color: Theme.of(context).colorScheme.primary,
                    opacity: dark ? 0.16 : 0.13,
                    seed: seed,
                  ),
                ),
              ),
            ),
          ),
          child,
        ],
      ),
    );
  }
}
