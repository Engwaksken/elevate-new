import 'package:dio/dio.dart';
import 'package:flutter/material.dart';

import '../core/lesson_info.dart';
import '../core/theme/app_theme.dart';
import '../screens/file_viewer_screen.dart';
import '../services/download_service.dart';
import 'feedback.dart';
import 'state_views.dart';

/// One lesson file, assignment attachment or submitted file.
///
/// View-only files only get a "View" action (in-app viewer, nothing saved).
/// Downloadable files (spreadsheets, CSV, ZIP and her own submissions) keep
/// Download → Open (any app on the phone), plus Share, Save to phone and
/// Remove offline copy.
class LearningFileTile extends StatefulWidget {
  const LearningFileTile({
    super.key,
    required this.file,
    this.downloadKey,
    this.offlineCacheKey,
    this.websiteUrl,
    this.compact = false,
  });

  final LearningFileInfo file;

  /// Offline downloads key; required for downloadable files.
  final String? downloadKey;

  /// App-private automatic copy kept for offline reading.
  final String? offlineCacheKey;

  /// Website page that shows the file, for types the app can't display.
  final String? websiteUrl;

  /// A row inside another card (assignments) instead of its own card.
  final bool compact;

  @override
  State<LearningFileTile> createState() => _LearningFileTileState();
}

class _LearningFileTileState extends State<LearningFileTile> {
  bool _available = false;
  String? _availableKey;
  bool _downloading = false;
  double? _progress;
  CancelToken? _cancel;

  LearningFileInfo get _file => widget.file;

  bool get _canDownload => _file.downloadable && widget.downloadKey != null;

  @override
  void initState() {
    super.initState();
    _check();
  }

  @override
  void didUpdateWidget(LearningFileTile oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.downloadKey != widget.downloadKey ||
        oldWidget.offlineCacheKey != widget.offlineCacheKey ||
        oldWidget.file.downloadable != widget.file.downloadable) {
      _check();
    }
  }

  @override
  void dispose() {
    _cancel?.cancel();
    super.dispose();
  }

  Future<void> _check() async {
    final key = widget.downloadKey;
    final cacheKey = widget.offlineCacheKey;
    if (!_file.downloadable) {
      final cached = cacheKey == null ? null : await _localPath(cacheKey);
      if (mounted) {
        setState(() {
          _available = cached != null;
          _availableKey = cached == null ? null : cacheKey;
        });
      }
      return;
    }
    if (key == null) {
      if (_available && mounted) setState(() => _available = false);
      return;
    }
    final manualPath = await _localPath(key);
    final automaticPath = manualPath == null && cacheKey != null
        ? await _localPath(cacheKey)
        : null;
    if (mounted) {
      setState(() {
        _available = manualPath != null || automaticPath != null;
        _availableKey = manualPath != null
            ? key
            : (automaticPath == null ? null : cacheKey);
      });
    }
  }

  Future<String?> _localPath(String key) async {
    try {
      return await DownloadService.instance.localPath(key);
    } catch (_) {
      // A missing/unavailable offline database should never block online use.
      return null;
    }
  }

  Future<void> _view() => FileViewerScreen.open(
        context,
        _file,
        websiteUrl: widget.websiteUrl,
        offlineCacheKey: widget.offlineCacheKey,
      );

  Future<void> _download() async {
    final key = widget.downloadKey;
    final path = _file.downloadPath;
    if (key == null || path == null) return;

    _cancel = CancelToken();
    setState(() {
      _downloading = true;
      _progress = null;
    });

    try {
      await DownloadService.instance.download(
        key: key,
        apiPath: path,
        title: _file.name,
        fileName: _file.name,
        downloadable: _file.downloadable,
        cancelToken: _cancel,
        onProgress: (value) {
          if (mounted) setState(() => _progress = value);
        },
      );
      if (!mounted) return;
      setState(() {
        _available = true;
        _availableKey = key;
      });
      showAppSnackBar(context, 'Saved for offline use.',
          actionLabel: 'Open', onAction: _open);
    } catch (error) {
      if (!mounted || (_cancel?.isCancelled ?? false)) return;
      showErrorSnackBar(context, error, onRetry: _download);
    } finally {
      if (mounted) setState(() => _downloading = false);
    }
  }

  Future<void> _open() async {
    final key = _availableKey ?? widget.downloadKey;
    if (key == null) return;
    try {
      await DownloadService.instance.open(key);
    } catch (error) {
      if (!mounted) return;
      showErrorSnackBar(context, error);
      await _check();
    }
  }

  Future<void> _share() async {
    final key = _availableKey ?? widget.downloadKey;
    if (key == null) return;
    try {
      await DownloadService.instance.share(key);
    } catch (error) {
      if (mounted) showErrorSnackBar(context, error);
    }
  }

  Future<void> _saveCopy() async {
    final key = _availableKey ?? widget.downloadKey;
    if (key == null) return;
    try {
      final saved = await DownloadService.instance.saveCopy(key);
      if (saved && mounted) showAppSnackBar(context, 'Saved to your phone.');
    } catch (error) {
      if (mounted) showErrorSnackBar(context, error);
    }
  }

  Future<void> _remove() async {
    final key = _availableKey ?? widget.downloadKey;
    if (key == null) return;
    final ok = await confirmDialog(
      context,
      title: 'Remove offline copy?',
      message:
          'The file will be deleted from this device. You can download it again later.',
      confirmLabel: 'Remove',
      destructive: true,
    );
    if (!ok) return;
    await DownloadService.instance.remove(key);
    await _check();
  }

  IconData get _icon {
    if (_available) return Icons.offline_pin_outlined;
    return switch (_file.viewKind) {
      FileViewKind.pdf => Icons.picture_as_pdf_outlined,
      FileViewKind.image => Icons.image_outlined,
      FileViewKind.video => Icons.movie_outlined,
      FileViewKind.audio => Icons.headphones_outlined,
      FileViewKind.text => Icons.article_outlined,
      FileViewKind.other => _file.downloadable
          ? Icons.table_chart_outlined
          : Icons.description_outlined,
    };
  }

  String get _details => [
        fileSizeLabel(_file.sizeBytes),
        if (!_canDownload) 'View only',
        if (_available) 'Available offline',
      ].whereType<String>().join(' · ');

  List<Widget> _actions({required bool compact}) {
    final name = _file.name;

    if (!_canDownload) {
      return [
        compact
            ? TextButton.icon(
                onPressed: _view,
                icon: const Icon(Icons.visibility_outlined),
                label: Text('View', semanticsLabel: 'View $name'),
              )
            : FilledButton.icon(
                onPressed: _view,
                icon: const Icon(Icons.visibility_outlined),
                label: Text('View', semanticsLabel: 'View $name'),
              ),
      ];
    }

    if (_downloading) {
      final percent = _progress == null ? null : (_progress! * 100).round();
      return [
        Semantics(
          label: percent == null
              ? 'Downloading $name'
              : 'Downloading $name, $percent percent',
          child: SizedBox(
            width: compact ? 120 : 200,
            child: ClipRRect(
              borderRadius: BorderRadius.circular(AppRadius.sm),
              child: LinearProgressIndicator(value: _progress),
            ),
          ),
        ),
        TextButton(
          onPressed: () => _cancel?.cancel(),
          child: Text('Cancel', semanticsLabel: 'Cancel download of $name'),
        ),
      ];
    }

    if (_available) {
      return [
        compact
            ? TextButton.icon(
                onPressed: _open,
                icon: const Icon(Icons.open_in_new),
                label: Text('Open', semanticsLabel: 'Open $name'),
              )
            : FilledButton.icon(
                onPressed: _open,
                icon: const Icon(Icons.open_in_new),
                label: Text('Open', semanticsLabel: 'Open $name'),
              ),
        // Open with another app, save to the phone, or remove the copy.
        PopupMenuButton<String>(
          tooltip: 'More options for $name',
          icon: const Icon(Icons.more_vert),
          onSelected: (value) => switch (value) {
            'share' => _share(),
            'save' => _saveCopy(),
            _ => _remove(),
          },
          itemBuilder: (_) => const [
            PopupMenuItem(
              value: 'share',
              child: ListTile(
                leading: Icon(Icons.ios_share_rounded),
                title: Text('Share / send to app'),
                subtitle: Text('WPS, Excel, Drive, WhatsApp…'),
                contentPadding: EdgeInsets.zero,
              ),
            ),
            PopupMenuItem(
              value: 'save',
              child: ListTile(
                leading: Icon(Icons.save_alt_rounded),
                title: Text('Save to phone'),
                subtitle: Text('Choose a folder, e.g. Downloads'),
                contentPadding: EdgeInsets.zero,
              ),
            ),
            PopupMenuItem(
              value: 'remove',
              child: ListTile(
                leading: Icon(Icons.delete_outline),
                title: Text('Remove offline copy'),
                contentPadding: EdgeInsets.zero,
              ),
            ),
          ],
        ),
      ];
    }

    return [
      compact
          ? TextButton.icon(
              onPressed: _download,
              icon: const Icon(Icons.download_outlined),
              label: Text('Download', semanticsLabel: 'Download $name'),
            )
          : FilledButton.icon(
              onPressed: _download,
              icon: const Icon(Icons.download_outlined),
              label: Text('Download', semanticsLabel: 'Download $name'),
            ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final details = _details;

    final header = Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(_icon, color: scheme.primary, size: widget.compact ? 24 : 32),
        SizedBox(width: widget.compact ? AppSpacing.sm : AppSpacing.md),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                _file.name,
                style: widget.compact
                    ? theme.textTheme.bodyMedium
                    : theme.textTheme.titleMedium,
              ),
              if (details.isNotEmpty)
                Text(
                  details,
                  style: theme.textTheme.bodySmall
                      ?.copyWith(color: scheme.onSurfaceVariant),
                ),
            ],
          ),
        ),
      ],
    );

    final actions = Wrap(
      spacing: AppSpacing.sm,
      runSpacing: AppSpacing.xs,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: _actions(compact: widget.compact),
    );

    if (widget.compact) {
      return Padding(
        padding: const EdgeInsets.only(top: AppSpacing.sm),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            header,
            Padding(
              padding: const EdgeInsets.only(left: AppSpacing.lg),
              child: actions,
            ),
          ],
        ),
      );
    }

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            header,
            if (!_canDownload) ...[
              const SizedBox(height: AppSpacing.sm),
              const InfoChip(
                  label: 'View only · stays in the app',
                  icon: Icons.lock_outline),
            ],
            const SizedBox(height: AppSpacing.md),
            actions,
          ],
        ),
      ),
    );
  }
}
