import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/theme/app_theme.dart';
import '../services/workspace_api.dart';
import '../widgets/state_views.dart';

/// "My tasks today" and "Waiting for your response" side by side on the staff
/// home. Both start closed; tapping one opens its list underneath.
class HomeFolds extends StatefulWidget {
  const HomeFolds({
    super.key,
    required this.today,
    required this.work,
    required this.onOpenTasks,
    required this.onOpenWork,
  });

  /// Counts and top three tasks, or null when the server does not send them.
  final Map<String, dynamic>? today;

  /// The server's `my_work` items.
  final List<Map<String, dynamic>> work;
  final VoidCallback onOpenTasks;
  final ValueChanged<String> onOpenWork;

  @override
  State<HomeFolds> createState() => _HomeFoldsState();
}

enum _Fold { tasks, waiting }

class _HomeFoldsState extends State<HomeFolds> {
  _Fold? _open;

  void _toggle(_Fold fold) => setState(() => _open = _open == fold ? null : fold);

  @override
  Widget build(BuildContext context) {
    final today = widget.today;
    final items = widget.work.where((i) => intOf(i['value']) > 0).toList();
    // Items marked as a warning need this person to act; the rest wait on someone else.
    bool needsAnswer(Map<String, dynamic> i) => i['tone'] == 'warning' || i['tone'] == 'danger';
    final toAnswer = items.where(needsAnswer).toList();
    final withOthers = items.where((i) => !needsAnswer(i)).toList();
    final answerCount = toAnswer.fold<int>(0, (sum, i) => sum + intOf(i['value']));
    final overdue = intOf(today?['overdue']);
    final toDo = intOf(today?['to_do']);

    final headers = [
      if (today != null)
        _FoldHeader(
          icon: Icons.checklist,
          title: 'My tasks today',
          summary: overdue > 0 ? '$toDo to do, $overdue overdue' : (toDo > 0 ? '$toDo to do' : 'All clear'),
          alert: overdue > 0,
          open: _open == _Fold.tasks,
          onTap: () => _toggle(_Fold.tasks),
        ),
      _FoldHeader(
        icon: Icons.reply,
        title: 'Waiting for your response',
        summary: answerCount > 0 ? '$answerCount to respond to' : 'All clear',
        alert: answerCount > 0,
        open: _open == _Fold.waiting,
        onTap: () => _toggle(_Fold.waiting),
      ),
    ];
    // Very large text needs the full width for each title.
    final stacked = MediaQuery.textScalerOf(context).scale(1) > 1.4;

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (stacked)
        for (final h in headers) Padding(padding: const EdgeInsets.only(bottom: AppSpacing.sm), child: h)
      else
        IntrinsicHeight(
          child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            for (final (i, h) in headers.indexed) ...[
              if (i > 0) const SizedBox(width: AppSpacing.sm),
              Expanded(child: h),
            ],
          ]),
        ),
      if (_open != null) ...[
        const SizedBox(height: AppSpacing.sm),
        Card(
          margin: EdgeInsets.zero,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: _open == _Fold.tasks ? _tasks(context, today ?? const {}) : _waiting(context, toAnswer, withOthers),
          ),
        ),
      ],
    ]);
  }

  List<Widget> _tasks(BuildContext context, Map<String, dynamic> today) {
    final top = listOf(today['top']);
    final more = intOf(today['to_do']) - top.length;
    final done = intOf(today['done']);
    return [
      if (top.isEmpty)
        ListTile(
          leading: const Icon(Icons.check_circle_outline),
          title: Text(done > 0 ? "All of today's tasks are done. Well done!" : 'No tasks for today.'),
        ),
      for (final t in top)
        ListTile(
          title: Text('${t['title']}'),
          subtitle: t['due_date'] == null
              ? null
              : Text(
                  '${t['overdue'] == true ? 'Overdue · due' : 'Due'} ${formatDateTime(t['due_date'], withTime: false) ?? ''}',
                  style: t['overdue'] == true ? TextStyle(color: Theme.of(context).colorScheme.error) : null,
                ),
          trailing: t['priority'] == 'high' || t['priority'] == 'urgent'
              ? StatusPill(label: humanise(t['priority']), tone: PillTone.warning, icon: Icons.flag_outlined)
              : null,
          onTap: widget.onOpenTasks,
        ),
      const Divider(height: 1),
      ListTile(
        title: Text(more > 0 ? 'Show all tasks ($more more)' : 'Open my tasks'),
        subtitle: done > 0 ? Text('$done done today') : null,
        trailing: const Icon(Icons.chevron_right),
        onTap: widget.onOpenTasks,
      ),
    ];
  }

  List<Widget> _waiting(
      BuildContext context, List<Map<String, dynamic>> toAnswer, List<Map<String, dynamic>> withOthers) {
    ListTile row(Map<String, dynamic> item) => ListTile(
          title: Text('${item['label']}'),
          trailing: Row(mainAxisSize: MainAxisSize.min, children: [
            Text('${item['value']}', style: Theme.of(context).textTheme.titleMedium),
            if (item['path'] != null) const Icon(Icons.chevron_right),
          ]),
          onTap: item['path'] == null ? null : () => widget.onOpenWork('${item['path']}'),
        );

    return [
      if (toAnswer.isEmpty)
        const ListTile(
          leading: Icon(Icons.check_circle_outline),
          title: Text('Nothing is waiting for your response.'),
        ),
      for (final i in toAnswer) row(i),
      if (withOthers.isNotEmpty) ...[
        const Divider(height: 1),
        const SectionHeader(
          title: 'With others',
          padding: EdgeInsets.fromLTRB(AppSpacing.lg, AppSpacing.md, AppSpacing.lg, 0),
        ),
        for (final i in withOthers) row(i),
      ],
    ];
  }
}

class _FoldHeader extends StatelessWidget {
  const _FoldHeader({
    required this.icon,
    required this.title,
    required this.summary,
    required this.alert,
    required this.open,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String summary;
  final bool alert;
  final bool open;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    return Card(
      margin: EdgeInsets.zero,
      child: Semantics(
        button: true,
        expanded: open,
        label: '$title. $summary',
        onTap: onTap,
        excludeSemantics: true,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.md),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Icon(icon, size: 20, color: scheme.primary),
                const Spacer(),
                Icon(open ? Icons.expand_less : Icons.expand_more, color: scheme.onSurfaceVariant),
              ]),
              const SizedBox(height: AppSpacing.xs),
              Text(title, style: theme.textTheme.titleSmall),
              Text(
                summary,
                style: theme.textTheme.bodySmall?.copyWith(
                  color: alert ? scheme.error : scheme.onSurfaceVariant,
                  fontWeight: alert ? FontWeight.w600 : null,
                ),
              ),
            ]),
          ),
        ),
      ),
    );
  }
}
