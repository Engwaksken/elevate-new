import 'dart:async';

import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/theme/app_theme.dart';
import '../services/api_service.dart';
import '../services/workspace_api.dart';
import '../widgets/selection_app_bar.dart';
import 'weekly_report_screens.dart';
import 'workspace_shell.dart';
import 'workspace_widgets.dart';

/// The bell's list for staff, mentors and employers. Tap opens a
/// notification; Select (or a long press) picks several to mark as read.
class WorkspaceNotificationsScreen extends StatefulWidget {
  const WorkspaceNotificationsScreen({super.key});

  @override
  State<WorkspaceNotificationsScreen> createState() => _WorkspaceNotificationsScreenState();
}

class _WorkspaceNotificationsScreenState extends State<WorkspaceNotificationsScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  List<Map<String, dynamic>> _items = const [];
  final _selected = <int>{};
  bool _selecting = false;
  bool _saving = false;

  Set<int> get _unread => {
        for (final n in _items)
          if (n['read_at'] == null) intOf(n['id']),
      };

  Future<Map<String, dynamic>> _load() async {
    final data = await WorkspaceApi.instance.notifications();
    if (mounted) {
      setState(() {
        _items = listOf(data['data']);
        _selected.retainAll(_unread);
        if (_unread.isEmpty) _selecting = false;
      });
    }
    return data;
  }

  Future<void> _reload() async => _loader.currentState?.reload();

  void _stopSelecting() => setState(() {
        _selecting = false;
        _selected.clear();
      });

  void _toggle(int id) => setState(() {
        _selecting = true;
        if (!_selected.remove(id)) _selected.add(id);
      });

  Future<void> _markSelected() async {
    setState(() => _saving = true);
    final ok = await runWorkspaceAction(
      context,
      () => WorkspaceApi.instance.markNotificationsRead(_selected.toList()),
      onDone: _reload,
    );
    if (!mounted) return;
    setState(() => _saving = false);
    if (ok) _stopSelecting();
  }

  Future<void> _open(Map<String, dynamic> n) async {
    final marked = WorkspaceApi.instance.markNotificationRead(intOf(n['id'])).catchError((_) {});
    final audiences = await ApiService.instance.audiences();
    if (!mounted) return;
    final place = placeForNotification('${n['type']} ${n['path'] ?? ''}', audiences);
    final screen = weeklyReportScreenFor(n['path']?.toString()) ?? (place == WorkspacePlace.notifications ? null : screenForPlace(place));
    if (screen != null) {
      unawaited(Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen)));
    } else if (n['path'] != null) {
      await openWebsite(context, '${n['path']}');
    }
    await marked;
    await _reload();
  }

  @override
  Widget build(BuildContext context) {
    final unread = _unread;
    return PopScope(
      canPop: !_selecting,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _stopSelecting();
      },
      child: Scaffold(
        appBar: _selecting
            ? SelectionAppBar(
                selected: _selected.length,
                total: unread.length,
                onClose: _stopSelecting,
                onToggleAll: () => setState(
                    () => _selected.length == unread.length ? _selected.clear() : _selected.addAll(unread)),
                onMarkRead: _saving ? null : _markSelected,
              )
            : AppBar(
                title: const Text('Notifications'),
                actions: [
                  if (unread.isNotEmpty) ...[
                    TextButton(onPressed: () => setState(() => _selecting = true), child: const Text('Select')),
                    IconButton(
                      tooltip: 'Mark all read',
                      icon: const Icon(Icons.done_all),
                      onPressed: () => runWorkspaceAction(context, () async {
                        await WorkspaceApi.instance.markAllNotificationsRead();
                        return {'message': 'All marked as read.'};
                      }, onDone: _reload),
                    ),
                  ],
                ],
              ),
        body: WorkspaceLoader(
          key: _loader,
          load: _load,
          builder: (context, data, reload) => RefreshableList(children: [
            if (_items.isEmpty) const InlineEmpty(icon: Icons.notifications_none, message: "You're all caught up."),
            for (final n in _items) _tile(context, n),
          ]),
        ),
      ),
    );
  }

  Widget _tile(BuildContext context, Map<String, dynamic> n) {
    final id = intOf(n['id']);
    final unread = n['read_at'] == null;
    final theme = Theme.of(context);
    return Card(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      color: _selected.contains(id) ? theme.colorScheme.secondaryContainer : null,
      child: ListTile(
        leading: _selecting && unread
            ? Checkbox(value: _selected.contains(id), semanticLabel: 'Select ${n['title']}', onChanged: (_) => _toggle(id))
            : Icon(unread ? Icons.circle : Icons.circle_outlined,
                size: 12, color: theme.colorScheme.primary, semanticLabel: unread ? 'Unread' : 'Read'),
        title: Text('${n['title']}', style: unread ? const TextStyle(fontWeight: FontWeight.w600) : null),
        subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          if ((n['message'] ?? '').toString().isNotEmpty)
            Text('${n['message']}', maxLines: 4, overflow: TextOverflow.ellipsis),
          Text(relativeTime(n['created_at']), style: theme.textTheme.bodySmall),
        ]),
        onLongPress: unread ? () => _toggle(id) : null,
        onTap: _selecting ? (unread ? () => _toggle(id) : null) : () => _open(n),
      ),
    );
  }
}
