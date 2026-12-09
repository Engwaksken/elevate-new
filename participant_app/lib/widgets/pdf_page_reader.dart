import 'dart:async';
import 'dart:math' as math;
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:printing/printing.dart';

import '../core/theme/app_theme.dart';

/// Reads a PDF page by page inside the app, with zoom for small print.
///
/// - Swipe or use the arrows to turn pages; tap the page number to jump.
/// - Pinch, double-tap or use the zoom buttons (up to 5×) to read notes and
///   small print; while zoomed in, dragging pans the page instead of turning it.
/// - Pages are re-rendered sharper as you zoom, so text stays crisp.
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

  /// Called with the 0-based page index and the page count after a turn.
  final void Function(int index, int pageCount)? onPageChanged;

  /// Shown when the PDF can't be opened at all.
  final Widget Function(BuildContext context, Object error)? onError;

  static const double minScale = 1;
  static const double maxScale = 5;
  static const List<double> _zoomSteps = [1, 1.5, 2, 3, 4, 5];

  @override
  State<PdfPageReader> createState() => _PdfPageReaderState();
}

class _PdfPageReaderState extends State<PdfPageReader> {
  /// Page sizes in inches (rendered at 1 dpi).
  List<Size> _pages = const [];
  Object? _error;
  PageController? _controller;
  int _current = 0;
  double _scale = 1;
  final TransformationController _transform = TransformationController();
  final GlobalKey _viewerKey = GlobalKey();
  TapDownDetails? _doubleTap;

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
    _transform
      ..removeListener(_onTransform)
      ..dispose();
    _controller?.dispose();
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
    });
    try {
      final sizes = <Size>[];
      await for (final page in Printing.raster(widget.bytes, dpi: 1)) {
        sizes.add(Size(page.width.toDouble(), page.height.toDouble()));
      }
      if (sizes.isEmpty) throw StateError("This document couldn't be opened.");
      final start = widget.initialPage.clamp(0, sizes.length - 1);
      if (!mounted) return;
      final old = _controller;
      setState(() {
        _pages = sizes;
        _current = start;
        _controller = PageController(initialPage: start);
      });
      old?.dispose();
    } catch (error) {
      if (mounted) setState(() => _error = error);
    }
  }

  void _onTransform() {
    final scale = _transform.value.getMaxScaleOnAxis();
    // The zoom label follows the gesture; ignore sub-percent jitter.
    if ((scale - _scale).abs() > 0.01) setState(() => _scale = scale);
  }

  bool get _zoomed => _scale > 1.01;

  /// Render quality bucket for a zoom level (1, 2 or 4× the fitted size).
  static int _quality(double scale) => scale < 1.5 ? 1 : (scale < 3 ? 2 : 4);

  void _onPageChanged(int index) {
    _transform.value = Matrix4.identity();
    setState(() {
      _current = index;
      _scale = 1;
    });
    _evictFarPages();
    widget.onPageChanged?.call(index, _pages.length);
  }

  void _evictFarPages() {
    for (final key in _images.keys.toList()) {
      final parts = key.split(':');
      final page = int.parse(parts[0]);
      final quality = int.parse(parts[1]);
      final keep = (page - _current).abs() <= 1 &&
          (quality == 1 || page == _current);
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

  void _goTo(int index) {
    final target = index.clamp(0, _pages.length - 1);
    _controller?.animateToPage(target,
        duration: const Duration(milliseconds: 250), curve: Curves.easeOut);
  }

  /// Zooms around the centre of the viewport ([focal] when given).
  void _zoomTo(double scale, {Offset? focal, Size? viewport}) {
    final target = scale.clamp(PdfPageReader.minScale, PdfPageReader.maxScale);
    if (target <= 1.001) {
      _transform.value = Matrix4.identity();
      return;
    }
    final size = viewport ?? _viewerKey.currentContext?.size ?? Size.zero;
    final point = focal ?? Offset(size.width / 2, size.height / 2);
    // Keep the page point under the finger (or the centre) in place.
    final scenePoint = _transform.toScene(point);
    _transform.value = Matrix4.identity()
      ..translateByDouble(point.dx, point.dy, 0, 1)
      ..scaleByDouble(target, target, 1, 1)
      ..translateByDouble(-scenePoint.dx, -scenePoint.dy, 0, 1);
  }

  void _zoomIn() {
    final next = PdfPageReader._zoomSteps
        .firstWhere((s) => s > _scale + 0.05, orElse: () => PdfPageReader.maxScale);
    _zoomTo(next);
  }

  void _zoomOut() {
    final previous = PdfPageReader._zoomSteps.reversed
        .firstWhere((s) => s < _scale - 0.05, orElse: () => PdfPageReader.minScale);
    _zoomTo(previous);
  }

  void _onDoubleTap() {
    if (_zoomed) {
      _zoomTo(1);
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
    final controller = _controller;
    if (controller == null || _pages.isEmpty) {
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

    return Column(children: [
      LinearProgressIndicator(
          value: (_current + 1) / _pages.length, minHeight: 3),
      Expanded(
        child: ColoredBox(
          color: theme.colorScheme.surfaceContainerHighest,
          child: PageView.builder(
            controller: controller,
            itemCount: _pages.length,
            // While zoomed in, a drag pans the page instead of turning it.
            physics: _zoomed
                ? const NeverScrollableScrollPhysics()
                : const PageScrollPhysics(),
            onPageChanged: _onPageChanged,
            itemBuilder: (context, index) {
              final isCurrent = index == _current;
              final page = _PdfPage(
                size: _pages[index],
                pageNumber: index + 1,
                quality: isCurrent ? _quality(_scale) : 1,
                render: (dpi, quality) => _render(index, dpi, quality),
              );
              if (!isCurrent) return page;
              return GestureDetector(
                onDoubleTapDown: (details) => _doubleTap = details,
                onDoubleTap: _onDoubleTap,
                child: InteractiveViewer(
                  key: _viewerKey,
                  transformationController: _transform,
                  minScale: PdfPageReader.minScale,
                  maxScale: PdfPageReader.maxScale,
                  child: page,
                ),
              );
            },
          ),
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
              label: 'Zoom $percent percent. Tap to fit the page.',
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
              onPressed: _scale < PdfPageReader.maxScale - 0.05 ? _zoomIn : null,
              icon: const Icon(Icons.zoom_in),
            ),
          ]),
        ),
      ),
    ]);
  }
}

/// One page, fitted to the screen and rendered sharp for the zoom level.
class _PdfPage extends StatefulWidget {
  const _PdfPage({
    required this.size,
    required this.pageNumber,
    required this.quality,
    required this.render,
  });

  /// Page size in inches.
  final Size size;
  final int pageNumber;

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
      if (mounted && _shown == null) setState(() => _error = error);
    });
  }

  @override
  Widget build(BuildContext context) {
    final pixelRatio = MediaQuery.devicePixelRatioOf(context);
    final size = widget.size;

    return LayoutBuilder(builder: (context, constraints) {
      final fit = math.min(constraints.maxWidth / size.width,
          constraints.maxHeight / size.height);
      final cap = math.sqrt(_PdfPage.maxPixels / (size.width * size.height));
      final double dpi = (fit * pixelRatio * widget.quality)
          .clamp(72.0, math.max(72.0, math.min(400.0, cap)))
          .toDouble();
      _request(dpi);

      final image = _shown;
      return Center(
        child: SizedBox(
          width: size.width * fit,
          height: size.height * fit,
          child: image == null
              ? Center(
                  child: _error != null
                      ? const Text("This page couldn't be shown.")
                      : const CircularProgressIndicator(),
                )
              : Semantics(
                  label: 'Page ${widget.pageNumber}',
                  image: true,
                  child: ColoredBox(
                    color: Colors.white,
                    child: RawImage(
                        image: image,
                        fit: BoxFit.contain,
                        filterQuality: FilterQuality.medium),
                  ),
                ),
        ),
      );
    });
  }
}
