import 'dart:async';
import 'dart:math' as math;
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:printing/printing.dart';

import '../core/theme/app_theme.dart';

/// Reads a PDF in the app as one continuous document, with zoom for small
/// print.
///
/// - Pages are stacked top to bottom and fitted to the screen width, so text
///   is as large as possible at 100%. Drag up and down to read through every
///   page; the arrows and the page number jump between pages.
/// - Pinch, double-tap or use the zoom buttons (up to 5×). Zooming keeps the
///   whole document scrollable: drag in any direction to move around and on
///   to the next page, without having to zoom out first.
/// - Only the pages on screen are rendered, and they are re-rendered sharper
///   as you zoom so text stays crisp.
///
/// The document only lives in memory: there is no save, share or print action.
class PdfPageReader extends StatefulWidget {
  const PdfPageReader({
    super.key,
    required this.bytes,
    this.initialPage = 0,
    this.onPageChanged,
    this.onError,
  });

  final Uint8List bytes;

  /// 0-based page to open at.
  final int initialPage;

  /// Called with the 0-based page index and the page count when the page in
  /// view changes.
  final void Function(int index, int pageCount)? onPageChanged;

  /// Shown when the PDF can't be opened at all.
  final Widget Function(BuildContext context, Object error)? onError;

  static const double minScale = 1;
  static const double maxScale = 5;
  static const List<double> _zoomSteps = [1, 1.5, 2, 3, 4, 5];

  /// Space between pages, and around the document.
  static const double _gap = 8;

  /// Resolution used to measure the pages when the document opens.
  static const double _measureDpi = 10;

  @override
  State<PdfPageReader> createState() => _PdfPageReaderState();
}

class _PdfPageReaderState extends State<PdfPageReader>
    with SingleTickerProviderStateMixin {
  /// Page sizes in inches.
  List<Size> _pages = const [];
  Object? _error;

  final TransformationController _transform = TransformationController();
  late final AnimationController _animation = AnimationController(
      vsync: this, duration: const Duration(milliseconds: 250))
    ..addListener(_onAnimate);
  Animation<Matrix4>? _tween;
  TapDownDetails? _doubleTap;

  /// Viewport size, and the page layout for its width (unscaled, in logical
  /// pixels): where each page starts and how tall it is.
  Size? _viewport;
  List<double> _tops = const [];
  List<double> _heights = const [];
  double _pageWidth = 0;
  double _contentHeight = 0;

  /// Page to show once the layout is known (opening, or after a resize).
  int? _pendingPage;

  int _current = 0;
  int _first = 0;
  int _last = 0;
  double _scale = 1;

  /// Rendered pages, keyed by "page:quality".
  final _images = <String, Future<ui.Image?>>{};

  @override
  void initState() {
    super.initState();
    _transform.addListener(_onTransform);
    _open();
  }

  @override
  void didUpdateWidget(PdfPageReader oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (!identical(oldWidget.bytes, widget.bytes)) {
      _disposeImages();
      _open();
    }
  }

  @override
  void dispose() {
    _animation.dispose();
    _transform
      ..removeListener(_onTransform)
      ..dispose();
    _disposeImages();
    super.dispose();
  }

  void _disposeImages() {
    for (final image in _images.values) {
      image.then((i) => i?.dispose());
    }
    _images.clear();
  }

  Future<void> _open() async {
    setState(() {
      _error = null;
      _pages = const [];
      _viewport = null;
    });
    try {
      final sizes = <Size>[];
      await for (final page
          in Printing.raster(widget.bytes, dpi: PdfPageReader._measureDpi)) {
        sizes.add(Size(
          math.max(1, page.width) / PdfPageReader._measureDpi,
          math.max(1, page.height) / PdfPageReader._measureDpi,
        ));
      }
      if (sizes.isEmpty) throw StateError("This document couldn't be opened.");
      if (!mounted) return;
      final start = widget.initialPage.clamp(0, sizes.length - 1);
      _transform.value = Matrix4.identity();
      setState(() {
        _pages = sizes;
        _current = start;
        _first = start;
        _last = start;
        _scale = 1;
        _pendingPage = start;
      });
    } catch (error) {
      if (mounted) setState(() => _error = error);
    }
  }

  // ---------------------------------------------------------------------------
  // Layout

  /// Lays the pages out for [viewport]'s width. Returns true when it changed.
  bool _layout(Size viewport) {
    final old = _viewport;
    if (old != null && (old.width - viewport.width).abs() < 0.5) {
      _viewport = viewport;
      return false;
    }
    _viewport = viewport;
    const gap = PdfPageReader._gap;
    _pageWidth = math.max(1, viewport.width - 2 * gap);
    final tops = <double>[];
    final heights = <double>[];
    var y = gap;
    for (final page in _pages) {
      final h = _pageWidth * page.height / page.width;
      tops.add(y);
      heights.add(h);
      y += h + gap;
    }
    _tops = tops;
    _heights = heights;
    _contentHeight = y;
    // A new width moves every page: go back to the page being read.
    if (old != null) _pendingPage ??= _current;
    return true;
  }

  /// Height of the scrollable content: never shorter than the viewport.
  double get _childHeight =>
      math.max(_contentHeight, _viewport?.height ?? _contentHeight);

  /// Keeps the document covering the viewport (no blank beyond its edges).
  Matrix4 _clamped(double scale, double tx, double ty) {
    final viewport = _viewport ?? Size.zero;
    final s = scale.clamp(PdfPageReader.minScale, PdfPageReader.maxScale);
    final minX = math.min(0.0, viewport.width - viewport.width * s);
    final minY = math.min(0.0, viewport.height - _childHeight * s);
    return Matrix4.identity()
      ..translateByDouble(tx.clamp(minX, 0.0), ty.clamp(minY, 0.0), 0, 1)
      ..scaleByDouble(s, s, 1, 1);
  }

  // ---------------------------------------------------------------------------
  // Scrolling and zooming

  void _onTransform() {
    final viewport = _viewport;
    if (viewport == null || _tops.isEmpty) return;
    final m = _transform.value;
    final scale = m.getMaxScaleOnAxis();
    final top = -m.getTranslation().y / scale;
    final bottom = top + viewport.height / scale;

    var first = _pageAt(top);
    var last = _pageAt(bottom);
    // The page being read: the one across the upper third of the screen, or
    // the last page once the end of the document is in view.
    final atEnd = bottom >= _contentHeight - PdfPageReader._gap - 1;
    final current =
        atEnd ? _pages.length - 1 : _pageAt(top + (bottom - top) / 3);
    first = first.clamp(0, _pages.length - 1);
    last = last.clamp(first, _pages.length - 1);

    final changedPage = current != _current;
    if (changedPage ||
        first != _first ||
        last != _last ||
        (scale - _scale).abs() > 0.01 ||
        _quality(scale) != _quality(_scale)) {
      setState(() {
        _current = current;
        _first = first;
        _last = last;
        _scale = scale;
      });
      _evictFarPages();
    }
    if (changedPage) widget.onPageChanged?.call(current, _pages.length);
  }

  /// Index of the page at vertical position [y] (unscaled content pixels).
  int _pageAt(double y) {
    var lo = 0, hi = _tops.length - 1;
    while (lo < hi) {
      final mid = (lo + hi + 1) >> 1;
      if (_tops[mid] <= y) {
        lo = mid;
      } else {
        hi = mid - 1;
      }
    }
    return lo;
  }

  bool get _zoomed => _scale > 1.01;

  /// Render quality bucket for a zoom level (1, 2 or 4× the fitted size).
  static int _quality(double scale) => scale < 1.5 ? 1 : (scale < 3 ? 2 : 4);

  void _evictFarPages() {
    for (final key in _images.keys.toList()) {
      final parts = key.split(':');
      final page = int.parse(parts[0]);
      final quality = int.parse(parts[1]);
      final near = page >= _first - 1 && page <= _last + 1;
      final onScreen = page >= _first && page <= _last;
      final keep = near && (quality == 1 || onScreen);
      if (!keep) _images.remove(key)?.then((i) => i?.dispose());
    }
  }

  Future<ui.Image?> _render(int index, double dpi, int quality) =>
      _images.putIfAbsent('$index:$quality', () async {
        final raster = await Printing.raster(widget.bytes,
                pages: [index], dpi: dpi)
            .first;
        return raster.toImage();
      });

  void _animateTo(Matrix4 target) {
    _animation.stop();
    _tween = Matrix4Tween(begin: _transform.value.clone(), end: target)
        .animate(CurvedAnimation(parent: _animation, curve: Curves.easeOut));
    _animation.forward(from: 0);
  }

  void _onAnimate() {
    final tween = _tween;
    if (tween != null) _transform.value = tween.value;
  }

  void _stopAnimation() {
    if (_animation.isAnimating) _animation.stop();
  }

  /// Scrolls so page [index] starts at the top of the screen.
  void _goTo(int index, {bool animate = true}) {
    if (_tops.isEmpty) return;
    final page = index.clamp(0, _pages.length - 1);
    final m = _transform.value;
    final scale = m.getMaxScaleOnAxis();
    final target = _clamped(scale, m.getTranslation().x,
        -(_tops[page] - PdfPageReader._gap) * scale);
    if (animate) {
      _animateTo(target);
    } else {
      _stopAnimation();
      _transform.value = target;
    }
  }

  /// Zooms around [focal] (a point in the viewport; the centre by default).
  void _zoomTo(double scale, {Offset? focal}) {
    final viewport = _viewport;
    if (viewport == null) return;
    final target = scale.clamp(PdfPageReader.minScale, PdfPageReader.maxScale);
    final point = focal ?? viewport.center(Offset.zero);
    // Keep the document point under the finger (or the centre) in place.
    final scene = _transform.toScene(point);
    _animateTo(_clamped(
      target,
      point.dx - scene.dx * target,
      point.dy - scene.dy * target,
    ));
  }

  void _zoomIn() {
    final next = PdfPageReader._zoomSteps.firstWhere(
        (s) => s > _scale + 0.05,
        orElse: () => PdfPageReader.maxScale);
    _zoomTo(next);
  }

  void _zoomOut() {
    final previous = PdfPageReader._zoomSteps.reversed.firstWhere(
        (s) => s < _scale - 0.05,
        orElse: () => PdfPageReader.minScale);
    _zoomTo(previous);
  }

  void _onDoubleTap() {
    if (_zoomed) {
      _zoomTo(1, focal: _doubleTap?.localPosition);
    } else {
      _zoomTo(2.5, focal: _doubleTap?.localPosition);
    }
  }

  Future<void> _askPage() async {
    final controller = TextEditingController(text: '${_current + 1}');
    final page = await showDialog<int>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Go to page'),
        content: TextField(
          controller: controller,
          autofocus: true,
          keyboardType: TextInputType.number,
          decoration: InputDecoration(helperText: '1 to ${_pages.length}'),
          onSubmitted: (v) => Navigator.of(context).pop(int.tryParse(v)),
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.of(context).pop(),
              child: const Text('Cancel')),
          FilledButton(
              onPressed: () =>
                  Navigator.of(context).pop(int.tryParse(controller.text)),
              child: const Text('Go')),
        ],
      ),
    );
    controller.dispose();
    if (page != null) _goTo(page - 1);
  }

  // ---------------------------------------------------------------------------
  // Build

  @override
  Widget build(BuildContext context) {
    final error = _error;
    if (error != null) {
      return widget.onError?.call(context, error) ??
          Center(
            child: Padding(
              padding: AppSpacing.pagePadding,
              child: Text("This document couldn't be opened.",
                  textAlign: TextAlign.center),
            ),
          );
    }
    if (_pages.isEmpty) {
      return const Center(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          CircularProgressIndicator(),
          SizedBox(height: AppSpacing.md),
          Text('Opening…'),
        ]),
      );
    }

    final theme = Theme.of(context);
    final percent = (_scale * 100).round();
    final quality = _quality(_scale);

    return Column(children: [
      LinearProgressIndicator(
          value: (_current + 1) / _pages.length, minHeight: 3),
      Expanded(
        child: ColoredBox(
          color: theme.colorScheme.surfaceContainerHighest,
          child: LayoutBuilder(builder: (context, constraints) {
            final viewport = constraints.biggest;
            if (_layout(viewport) || _pendingPage != null) {
              WidgetsBinding.instance.addPostFrameCallback((_) {
                if (!mounted) return;
                final page = _pendingPage;
                _pendingPage = null;
                if (page != null) {
                  _goTo(page, animate: false);
                } else {
                  _transform.value = _clamped(
                      _scale,
                      _transform.value.getTranslation().x,
                      _transform.value.getTranslation().y);
                }
                _onTransform();
              });
            }
            return GestureDetector(
              onDoubleTapDown: (details) => _doubleTap = details,
              onDoubleTap: _onDoubleTap,
              child: InteractiveViewer(
                transformationController: _transform,
                constrained: false,
                minScale: PdfPageReader.minScale,
                maxScale: PdfPageReader.maxScale,
                boundaryMargin: EdgeInsets.zero,
                onInteractionStart: (_) => _stopAnimation(),
                child: SizedBox(
                  width: viewport.width,
                  height: _childHeight,
                  child: Stack(children: [
                    for (var i = 0; i < _pages.length; i++)
                      Positioned(
                        left: PdfPageReader._gap,
                        top: _tops[i],
                        width: _pageWidth,
                        height: _heights[i],
                        child: _PdfPage(
                          key: ValueKey(i),
                          size: _pages[i],
                          displayWidth: _pageWidth,
                          pageNumber: i + 1,
                          active: i >= _first - 1 && i <= _last + 1,
                          quality: i >= _first && i <= _last ? quality : 1,
                          render: (dpi, q) => _render(i, dpi, q),
                        ),
                      ),
                  ]),
                ),
              ),
            );
          }),
        ),
      ),
      SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.symmetric(
              horizontal: AppSpacing.sm, vertical: AppSpacing.xs),
          child: Row(children: [
            IconButton(
              tooltip: 'Previous page',
              onPressed: _current > 0 ? () => _goTo(_current - 1) : null,
              icon: const Icon(Icons.chevron_left),
            ),
            Expanded(
              child: TextButton(
                onPressed: _askPage,
                child: Text('Page ${_current + 1} of ${_pages.length}'),
              ),
            ),
            IconButton(
              tooltip: 'Next page',
              onPressed: _current < _pages.length - 1
                  ? () => _goTo(_current + 1)
                  : null,
              icon: const Icon(Icons.chevron_right),
            ),
            const SizedBox(
                height: 24, child: VerticalDivider(width: AppSpacing.md)),
            IconButton(
              tooltip: 'Zoom out',
              onPressed: _zoomed ? _zoomOut : null,
              icon: const Icon(Icons.zoom_out),
            ),
            Semantics(
              label: 'Zoom $percent percent. Tap to fit the page width.',
              button: true,
              excludeSemantics: true,
              child: TextButton(
                style: TextButton.styleFrom(
                    minimumSize: const Size(56, 40),
                    padding: const EdgeInsets.symmetric(horizontal: 6)),
                onPressed: _zoomed ? () => _zoomTo(1) : null,
                child: Text('$percent%'),
              ),
            ),
            IconButton(
              tooltip: 'Zoom in',
              onPressed:
                  _scale < PdfPageReader.maxScale - 0.05 ? _zoomIn : null,
              icon: const Icon(Icons.zoom_in),
            ),
          ]),
        ),
      ),
    ]);
  }
}

/// One page of the document, rendered sharp for the zoom level while it is
/// on or near the screen.
class _PdfPage extends StatefulWidget {
  const _PdfPage({
    super.key,
    required this.size,
    required this.displayWidth,
    required this.pageNumber,
    required this.active,
    required this.quality,
    required this.render,
  });

  /// Page size in inches.
  final Size size;

  /// Width the page is laid out at, in logical pixels (before zoom).
  final double displayWidth;
  final int pageNumber;

  /// Whether the page is on or near the screen. Inactive pages drop their
  /// image and show a blank sheet.
  final bool active;

  /// 1, 2 or 4: how many times sharper than the fitted size to render.
  final int quality;
  final Future<ui.Image?> Function(double dpi, int quality) render;

  /// Upper bound on rendered pixels per page (~48 MB as RGBA).
  static const double maxPixels = 12e6;

  @override
  State<_PdfPage> createState() => _PdfPageState();
}

class _PdfPageState extends State<_PdfPage> {
  /// Own clone of the rendered page: the reader's cache may dispose its copy
  /// at any time, and the lower-quality image stays up until a sharper one is
  /// ready.
  ui.Image? _shown;
  Object? _error;
  String? _requested;

  @override
  void didUpdateWidget(_PdfPage oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (!widget.active && oldWidget.active) {
      _shown?.dispose();
      _shown = null;
      _requested = null;
      _error = null;
    }
  }

  @override
  void dispose() {
    _shown?.dispose();
    super.dispose();
  }

  void _request(double dpi) {
    final key = '${widget.quality}:${dpi.toStringAsFixed(1)}';
    if (_requested == key) return;
    _requested = key;
    widget.render(dpi, widget.quality).then((image) {
      // Ignore renders that a newer request (zoom changed) has replaced.
      if (!mounted || image == null || _requested != key) return;
      final previous = _shown;
      setState(() {
        _shown = image.clone();
        _error = null;
      });
      previous?.dispose();
    }, onError: (Object error) {
      if (mounted && _requested == key && _shown == null) {
        setState(() => _error = error);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final size = widget.size;
    if (widget.active) {
      final pixelRatio = MediaQuery.devicePixelRatioOf(context);
      final fit = widget.displayWidth / size.width;
      final cap = math.sqrt(_PdfPage.maxPixels / (size.width * size.height));
      final double dpi = (fit * pixelRatio * widget.quality)
          .clamp(72.0, math.max(72.0, math.min(400.0, cap)))
          .toDouble();
      _request(dpi);
    }

    final image = _shown;
    return Semantics(
      label: 'Page ${widget.pageNumber}',
      image: true,
      child: ColoredBox(
        color: Colors.white,
        child: image != null
            ? RawImage(
                image: image,
                fit: BoxFit.fill,
                filterQuality: FilterQuality.medium)
            : !widget.active
                ? null
                : Center(
                    child: _error != null
                        ? const Text("This page couldn't be shown.")
                        : const CircularProgressIndicator(),
                  ),
      ),
    );
  }
}
