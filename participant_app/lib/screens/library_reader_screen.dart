import 'dart:async';
import 'dart:typed_data';

import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../services/api_service.dart';
import '../services/secure_screen.dart';
import '../widgets/pdf_page_reader.dart';
import '../widgets/state_views.dart';

/// Reads a library PDF page by page: opens at the saved page, swipe or use
/// the arrows to turn pages, and pinch, double-tap or use the zoom buttons to
/// read small print. The current page is saved to the server (shared with the
/// website's "Continue reading"). Books are read online only; nothing is
/// saved to the phone, and on Android screenshots are blocked while the
/// reader is open.
class LibraryReaderScreen extends StatefulWidget {
  const LibraryReaderScreen({
    super.key,
    required this.bookId,
    required this.title,
    this.startPage = 1,
    this.loadPdf,
    this.saveProgress,
  });

  final int bookId;
  final String title;

  /// 1-based page to open at.
  final int startPage;

  /// Injectable for tests; default to [ApiService].
  final Future<Uint8List> Function()? loadPdf;
  final Future<void> Function(int page, int totalPages)? saveProgress;

  @override
  State<LibraryReaderScreen> createState() => _LibraryReaderScreenState();
}

class _LibraryReaderScreenState extends State<LibraryReaderScreen> {
  /// How long to wait after the last page turn before saving.
  static const _saveDelay = Duration(seconds: 2);

  Uint8List? _pdf;
  Object? _error;
  int _page = 1;
  int _total = 0;
  int? _savedPage;
  Timer? _saveTimer;

  @override
  void initState() {
    super.initState();
    unawaited(SecureScreen.acquire());
    _page = widget.startPage < 1 ? 1 : widget.startPage;
    _savedPage = _page;
    _open();
  }

  @override
  void dispose() {
    _saveTimer?.cancel();
    unawaited(_save());
    unawaited(SecureScreen.release());
    super.dispose();
  }

  Future<void> _open() async {
    setState(() => _error = null);
    try {
      final pdf = await (widget.loadPdf ??
          () => ApiService.instance.libraryBookPdf(widget.bookId))();
      if (mounted) setState(() => _pdf = pdf);
    } catch (error) {
      if (mounted) setState(() => _error = error);
    }
  }

  void _onPageChanged(int index, int total) {
    _page = index + 1;
    _total = total;
    _saveTimer?.cancel();
    _saveTimer = Timer(_saveDelay, _save);
  }

  Future<void> _save() async {
    if (_total == 0 || _page == _savedPage) return;
    final page = _page;
    try {
      final save = widget.saveProgress ??
          (int p, int total) => ApiService.instance
              .saveLibraryProgress(widget.bookId, page: p, totalPages: total);
      await save(page, _total);
      _savedPage = page;
    } catch (_) {
      // Progress is a convenience; reading carries on if it can't be saved.
    }
  }

  @override
  Widget build(BuildContext context) {
    final pdf = _pdf;
    final error = _error;

    return Scaffold(
      appBar: AppBar(
          title: Text(widget.title,
              maxLines: 1, overflow: TextOverflow.ellipsis)),
      body: pdf != null
          ? PdfPageReader(
              bytes: pdf,
              initialPage: widget.startPage - 1,
              onPageChanged: _onPageChanged,
              onError: (context, error) =>
                  ErrorState(error: error, onRetry: _open),
            )
          : error != null
              ? ErrorState(error: error, onRetry: _open)
              : const Center(
                  child: Column(mainAxisSize: MainAxisSize.min, children: [
                    CircularProgressIndicator(),
                    SizedBox(height: AppSpacing.md),
                    Text('Opening book…'),
                  ]),
                ),
    );
  }
}
