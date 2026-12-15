import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/learning_file.dart';
import '../core/theme/app_theme.dart';
import '../services/download_service.dart';
import '../services/local_database.dart';
import '../widgets/feedback.dart';
import '../widgets/state_views.dart';
import 'file_viewer_screen.dart';

class DownloadsScreen extends StatefulWidget {
  const DownloadsScreen({super.key});

  /// The in-app reader's view of an automatically saved copy.
  static LearningFileInfo readerFile(Map<String, dynamic> item) =>
      LearningFileInfo({
        'name': item['file_name']?.toString() ?? 'Offline file',
        'download_path': item['source_url']?.toString(),
      });

  /// "Lesson file", "Certificate", ... for an automatic copy's key.
  static String kindLabel(String key) {
    final rest = key.substring(DownloadService.offlineCachePrefix.length);
    if (rest.startsWith('lesson_')) return 'Lesson file';
    if (rest.startsWith('assignment_')) return 'Assignment file';
    if (rest.startsWith('certificate_')) return 'Certificate';
    if (rest.startsWith('resume_')) return 'Resume';
    if (rest.startsWith('cover_letter_')) return 'Cover letter';
    return 'Saved file';
  }

  @override
  State<DownloadsScreen> createState() => _DownloadsScreenState();
}

class _DownloadsScreenState extends State<DownloadsScreen> {
  List<Map<String, dynamic>>? _items;
  Object? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      // Course files that are view-only now never stay on the device.
      await DownloadService.instance.purgeViewOnlyCopies();
      // Both her own downloads and the copies saved automatically on Wi-Fi
      // for offline reading; rows whose file is gone are dropped.
      final rows = <Map<String, dynamic>>[];
      for (final row in await LocalDatabase.instance.downloads()) {
        final key = row['download_key']?.toString() ?? '';
        if (await DownloadService.instance.localPath(key) != null) rows.add(row);
      }
      if (mounted) {
        setState(() {
          _items = rows.map(Map<String, dynamic>.from).toList();
          _error = null;
        });
      }
    } catch (error) {
      if (mounted) setState(() => _error = error);
    }
  }

  Future<void> _open(Map<String, dynamic> item) async {
    final key = item['download_key'].toString();
    if (DownloadService.isAutomaticCacheKey(key)) {
      // Automatic copies are only read inside the app.
      await FileViewerScreen.open(
        context,
        DownloadsScreen.readerFile(item),
        offlineCacheKey: key,
      );
      return;
    }
    try {
      await DownloadService.instance.open(item['download_key'].toString());
    } catch (error) {
      if (mounted) showErrorSnackBar(context, error);
      await _load();
    }
  }

  Future<void> _action(String value, Map<String, dynamic> item) async {
    final key = item['download_key'].toString();
    try {
      switch (value) {
        case 'open':
          await _open(item);
        case 'share':
          await DownloadService.instance.share(key);
        case 'save':
          if (await DownloadService.instance.saveCopy(key) && mounted) {
            showAppSnackBar(context, 'Saved to your phone.');
          }
        default:
          await _remove(item);
      }
    } catch (error) {
      if (mounted) showErrorSnackBar(context, error);
    }
  }

  Future<void> _remove(Map<String, dynamic> item) async {
    final ok = await confirmDialog(
      context,
      title: 'Remove offline copy?',
      message: '"${item['file_name']}" will be deleted from this device.',
      confirmLabel: 'Remove',
      destructive: true,
    );
    if (!ok) return;
    await DownloadService.instance.remove(item['download_key'].toString());
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Offline downloads')),
      body: SafeArea(top: false, child: _content()),
    );
  }

  Widget _content() {
    if (_error != null) return ErrorState(error: _error!, onRetry: _load);
    final items = _items;
    if (items == null) return const LoadingSkeleton();

    final own = items
        .where((i) => !DownloadService.isAutomaticCacheKey(i['download_key'].toString()))
        .toList();
    final saved = items
        .where((i) => DownloadService.isAutomaticCacheKey(i['download_key'].toString()))
        .toList();

    return RefreshIndicator(
      onRefresh: _load,
      child: items.isEmpty
          ? const EmptyState(
              icon: Icons.download_outlined,
              title: 'No offline files yet',
              message: 'Your lesson files, certificates and resumes are saved here '
                  'automatically when you are on Wi-Fi, so you can read them without '
                  'an internet connection. Spreadsheets, CSV and ZIP files you download '
                  'also appear here.',
            )
          : ListView(
              padding: AppSpacing.listPadding,
              children: [
                if (own.isNotEmpty) ...[
                  const SectionHeader(title: 'Your downloads'),
                  for (final item in own) ...[
                    _tile(item, subtitle: 'Downloaded ${relativeTime(item['downloaded_at'])}', removable: true),
                    const SizedBox(height: AppSpacing.sm),
                  ],
                ],
                if (saved.isNotEmpty) ...[
                  const SectionHeader(title: 'Saved for offline reading'),
                  for (final item in saved) ...[
                    _tile(
                      item,
                      subtitle: '${DownloadsScreen.kindLabel(item['download_key'].toString())}'
                          ' · Saved ${relativeTime(item['downloaded_at'])}',
                    ),
                    const SizedBox(height: AppSpacing.sm),
                  ],
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
                    child: Text(
                      'Saved automatically on Wi-Fi. These open in the app.',
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                  ),
                ],
              ],
            ),
    );
  }

  Widget _tile(Map<String, dynamic> item, {required String subtitle, bool removable = false}) {
    final name = item['file_name']?.toString() ?? 'Offline file';
    return Card(
      child: ListTile(
        leading: CircleAvatar(
          child: Icon(removable ? Icons.description_outlined : Icons.offline_pin_outlined),
        ),
        title: Text(name),
        subtitle: Text(subtitle),
        onTap: () => _open(item),
        trailing: removable
            ? PopupMenuButton<String>(
                tooltip: 'More options for $name',
                onSelected: (value) => _action(value, item),
                itemBuilder: (_) => const [
                  PopupMenuItem(
                    value: 'open',
                    child: ListTile(leading: Icon(Icons.open_in_new), title: Text('Open with…'), contentPadding: EdgeInsets.zero),
                  ),
                  PopupMenuItem(
                    value: 'share',
                    child: ListTile(leading: Icon(Icons.ios_share_rounded), title: Text('Share / send to app'), contentPadding: EdgeInsets.zero),
                  ),
                  PopupMenuItem(
                    value: 'save',
                    child: ListTile(leading: Icon(Icons.save_alt_rounded), title: Text('Save to phone'), contentPadding: EdgeInsets.zero),
                  ),
                  PopupMenuItem(
                    value: 'remove',
                    child: ListTile(leading: Icon(Icons.delete_outline), title: Text('Remove offline copy'), contentPadding: EdgeInsets.zero),
                  ),
                ],
              )
            : const Icon(Icons.chevron_right),
      ),
    );
  }
}
