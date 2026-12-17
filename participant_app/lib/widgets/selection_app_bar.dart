import 'package:flutter/material.dart';

/// App bar shown while picking several notifications to mark as read.
class SelectionAppBar extends StatelessWidget implements PreferredSizeWidget {
  const SelectionAppBar({
    super.key,
    required this.selected,
    required this.total,
    required this.onClose,
    required this.onToggleAll,
    required this.onMarkRead,
  });

  final int selected;

  /// How many could be selected.
  final int total;
  final VoidCallback onClose;
  final VoidCallback onToggleAll;

  /// Null while the change is being saved.
  final VoidCallback? onMarkRead;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  Widget build(BuildContext context) {
    final all = total > 0 && selected == total;
    return AppBar(
      leading: IconButton(tooltip: 'Stop selecting', onPressed: onClose, icon: const Icon(Icons.close)),
      title: Semantics(liveRegion: true, child: Text('$selected selected')),
      actions: [
        IconButton(
          tooltip: all ? 'Clear selection' : 'Select all unread',
          onPressed: total == 0 ? null : onToggleAll,
          icon: Icon(all ? Icons.deselect : Icons.select_all),
        ),
        IconButton(
          tooltip: 'Mark selected as read',
          onPressed: selected == 0 ? null : onMarkRead,
          icon: const Icon(Icons.mark_email_read_outlined),
        ),
        const SizedBox(width: 4),
      ],
    );
  }
}
