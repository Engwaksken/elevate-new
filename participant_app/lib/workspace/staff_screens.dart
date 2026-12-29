import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/theme/app_theme.dart';
import '../services/workspace_api.dart';
import '../widgets/feedback.dart';
import '../widgets/progress_widgets.dart';
import '../widgets/state_views.dart';
import 'leave_calendar_screen.dart';
import 'workspace_widgets.dart';

WorkspaceApi get _api => WorkspaceApi.instance;

/* ===================================================================== tasks */

class TasksScreen extends StatefulWidget {
  const TasksScreen({super.key});

  @override
  State<TasksScreen> createState() => _TasksScreenState();
}

class _TasksScreenState extends State<TasksScreen> {
  String _view = 'today';
  final _loader = GlobalKey<WorkspaceLoaderState>();
  Map<String, dynamic> _last = const {};

  Future<Map<String, dynamic>> _load() async => _last = await _api.tasks(view: _view);

  void _setView(String view) {
    setState(() => _view = view);
    _loader.currentState?.reload();
  }

  Future<void> _addTask() async {
    final title = TextEditingController();
    final description = TextEditingController();
    DateTime? due = DateTime.now();
    var priority = 'medium';
    String? kpi;
    final kpis = listOf(_last['kpis']);

    await showFormSheet(
      context,
      title: 'Add a task',
      submitLabel: 'Add task',
      fields: (context, setState, errors) => Column(
        children: [
          TextField(controller: title, decoration: InputDecoration(labelText: 'What needs doing?', errorText: errors['title']), textCapitalization: TextCapitalization.sentences),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: description, decoration: const InputDecoration(labelText: 'Details (optional)'), maxLines: 3),
          const SizedBox(height: AppSpacing.md),
          DateField(label: 'Due date', value: due, onChanged: (d) => setState(() => due = d), errorText: errors['due_date']),
          const SizedBox(height: AppSpacing.md),
          DropdownButtonFormField<String>(
            initialValue: priority,
            decoration: const InputDecoration(labelText: 'Priority'),
            items: [for (final p in const ['low', 'medium', 'high', 'urgent']) DropdownMenuItem(value: p, child: Text(humanise(p)))],
            onChanged: (v) => setState(() => priority = v ?? 'medium'),
          ),
          if (kpis.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.md),
            DropdownButtonFormField<String?>(
              initialValue: kpi,
              isExpanded: true,
              decoration: InputDecoration(labelText: 'KPI (optional)', errorText: errors['kpi']),
              items: [
                const DropdownMenuItem<String?>(value: null, child: Text('Not linked to a KPI')),
                for (final k in kpis) DropdownMenuItem<String?>(value: k['key']?.toString(), child: Text('${k['title']}', overflow: TextOverflow.ellipsis)),
              ],
              onChanged: (v) => setState(() => kpi = v),
            ),
          ],
        ],
      ),
      onSubmit: (errors) => submitSheet(
        context,
        errors,
        () => _api.addTask({
          'title': title.text.trim(),
          if (description.text.trim().isNotEmpty) 'description': description.text.trim(),
          if (due != null) 'due_date': apiDate(due!),
          'priority': priority,
          if (kpi != null) 'kpi': kpi,
        }),
        onDone: () async => _loader.currentState?.reload(),
      ),
    );
  }

  Future<void> _complete(Map<String, dynamic> task) async {
    final outcome = TextEditingController();
    await showFormSheet(
      context,
      title: 'Mark as done',
      submitLabel: 'Done',
      fields: (context, setState, errors) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('${task['title']}', style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: outcome, decoration: const InputDecoration(labelText: 'What was the result? (optional)'), maxLines: 3),
        ],
      ),
      onSubmit: (errors) => submitSheet(
        context,
        errors,
        () => _api.updateTask(intOf(task['id']), status: 'completed', outcome: outcome.text),
        onDone: () async => _loader.currentState?.reload(),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(onPressed: _addTask, icon: const Icon(Icons.add), label: const Text('Add task')),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(AppSpacing.page, AppSpacing.md, AppSpacing.page, 0),
            child: SegmentedButton<String>(
              segments: const [
                ButtonSegment(value: 'today', label: Text('Today')),
                ButtonSegment(value: 'week', label: Text('This week')),
                ButtonSegment(value: 'past', label: Text('Past')),
              ],
              selected: {_view},
              onSelectionChanged: (s) => _setView(s.first),
            ),
          ),
          Expanded(
            child: WorkspaceLoader(
              key: _loader,
              load: _load,
              builder: (context, data, reload) {
                final groups = listOf(data['groups']).where((g) => listOf(g['tasks']).isNotEmpty).toList();
                return RefreshableList(children: [
                  if (groups.isEmpty)
                    InlineEmpty(icon: Icons.task_alt, message: _view == 'today' ? 'Nothing due today. Add a task to plan your day.' : 'No tasks here.'),
                  for (final g in groups) ...[
                    SectionHeader(title: '${g['label']}'),
                    for (final t in listOf(g['tasks']))
                      _TaskTile(
                        task: t,
                        onComplete: () => _complete(t),
                        onStart: () => runWorkspaceAction(context, () => _api.updateTask(intOf(t['id']), status: 'in_progress'), onDone: reload),
                        onMove: () => runWorkspaceAction(context, () => _api.moveTask(intOf(t['id'])), onDone: reload),
                        onReopen: () => runWorkspaceAction(context, () => _api.updateTask(intOf(t['id']), status: 'in_progress'), onDone: reload),
                      ),
                  ],
                ]);
              },
            ),
          ),
        ],
      ),
    );
  }
}

class _TaskTile extends StatelessWidget {
  const _TaskTile({required this.task, required this.onComplete, required this.onStart, required this.onMove, required this.onReopen});

  final Map<String, dynamic> task;
  final VoidCallback onComplete;
  final VoidCallback onStart;
  final VoidCallback onMove;
  final VoidCallback onReopen;

  @override
  Widget build(BuildContext context) {
    final done = task['status'] == 'completed';
    final overdue = task['overdue'] == true;
    final due = task['due_date'] == null ? null : formatDateTime(task['due_date'], withTime: false);
    return Card(
      child: ListTile(
        leading: Checkbox(
          value: done,
          semanticLabel: done ? 'Done' : 'Mark as done',
          onChanged: (_) => done ? onReopen() : onComplete(),
        ),
        title: Text('${task['title']}', style: done ? const TextStyle(decoration: TextDecoration.lineThrough) : null),
        subtitle: Wrap(
          spacing: AppSpacing.sm,
          runSpacing: AppSpacing.xs,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            if (due != null) Text(overdue ? 'Overdue · due $due' : 'Due $due', style: overdue ? TextStyle(color: Theme.of(context).colorScheme.error) : null),
            if (task['kpi'] != null) Text('KPI: ${task['kpi']}'),
            if (task['priority'] == 'high' || task['priority'] == 'urgent') StatusPill(label: humanise(task['priority']), tone: PillTone.warning, icon: Icons.flag_outlined),
            if (task['status'] == 'in_progress') const StatusPill(label: 'In progress', tone: PillTone.accent),
          ],
        ),
        trailing: done
            ? null
            : PopupMenuButton<String>(
                tooltip: 'Task actions',
                onSelected: (v) => switch (v) { 'start' => onStart(), 'move' => onMove(), _ => onComplete() },
                itemBuilder: (_) => [
                  const PopupMenuItem(value: 'done', child: Text('Mark as done')),
                  if (task['status'] != 'in_progress') const PopupMenuItem(value: 'start', child: Text('Start working on it')),
                  const PopupMenuItem(value: 'move', child: Text('Move to next working day')),
                ],
              ),
      ),
    );
  }
}

/* ===================================================================== leave */

class LeaveScreen extends StatefulWidget {
  const LeaveScreen({super.key});

  @override
  State<LeaveScreen> createState() => _LeaveScreenState();
}

class _LeaveScreenState extends State<LeaveScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  Map<String, dynamic> _last = const {};

  Future<void> _apply() async {
    final types = listOf(_last['types']);
    if (types.isEmpty) {
      showAppSnackBar(context, 'HR has not set up any leave types yet.');
      return;
    }
    var type = types.first;
    DateTime? start;
    DateTime? end;
    String? file;
    final reason = TextEditingController();

    await showFormSheet(
      context,
      title: 'Apply for leave',
      submitLabel: 'Send for approval',
      fields: (context, setState, errors) {
        final needsDoc = type['requires_attachment'] == true;
        final remaining = type['remaining'];
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            DropdownButtonFormField<int>(
              initialValue: intOf(type['id']),
              isExpanded: true,
              decoration: InputDecoration(labelText: 'Leave type', errorText: errors['leave_type_id']),
              items: [for (final t in types) DropdownMenuItem(value: intOf(t['id']), child: Text('${t['name']}'))],
              onChanged: (v) => setState(() => type = types.firstWhere((t) => intOf(t['id']) == v)),
            ),
            if (remaining != null)
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.xs),
                child: Text('${formatNumber(remaining)} days left this year', style: Theme.of(context).textTheme.bodySmall),
              ),
            const SizedBox(height: AppSpacing.md),
            DateField(label: 'First day', value: start, firstDate: DateTime.now(), errorText: errors['start_date'], onChanged: (d) => setState(() {
              start = d;
              if (end == null || end!.isBefore(d)) end = d;
            })),
            const SizedBox(height: AppSpacing.md),
            DateField(label: 'Last day', value: end, firstDate: start ?? DateTime.now(), errorText: errors['end_date'], onChanged: (d) => setState(() => end = d)),
            const SizedBox(height: AppSpacing.md),
            TextField(controller: reason, decoration: InputDecoration(labelText: 'Reason (optional)', errorText: errors['reason']), maxLines: 2),
            const SizedBox(height: AppSpacing.md),
            AttachmentPicker(path: file, required: needsDoc, errorText: errors['attachment'], onChanged: (p) => setState(() => file = p)),
          ],
        );
      },
      onSubmit: (errors) async {
        if (start == null || end == null) {
          errors['start_date'] = 'Choose the first and last day.';
          return false;
        }
        return submitSheet(
          context,
          errors,
          () => _api.applyForLeave(typeId: intOf(type['id']), startDate: apiDate(start!), endDate: apiDate(end!), reason: reason.text, attachmentPath: file),
          onDone: () async => _loader.currentState?.reload(),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(onPressed: _apply, icon: const Icon(Icons.event_available), label: const Text('Apply')),
      body: WorkspaceLoader(
        key: _loader,
        load: () async => _last = await _api.leave(),
        builder: (context, data, reload) {
          if (data['has_staff_record'] != true) {
            return const RefreshableList(children: [
              NoticeCard(icon: Icons.info_outline, message: 'Your staff record is not set up yet, so leave cannot be requested. Please ask HR to add you as an employee.'),
            ]);
          }
          final types = listOf(data['types']).where((t) => t['remaining'] != null).toList();
          final requests = listOf(data['requests']);
          final stats = data['stats'];
          return RefreshableList(children: [
            if (data['can_see_calendar'] == true) ...[
              OutlinedButton.icon(
                onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LeaveCalendarScreen())),
                icon: const Icon(Icons.calendar_month_outlined),
                label: const Text('See who is on leave'),
              ),
              const SizedBox(height: AppSpacing.md),
            ],
            if (stats is Map) ...[
              _LeaveStats(Map<String, dynamic>.from(stats)),
              const SizedBox(height: AppSpacing.lg),
            ],
            const SectionHeader(title: 'Days left this year', padding: EdgeInsets.only(bottom: AppSpacing.sm)),
            Wrap(
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.sm,
              children: [for (final t in types) InfoChip(label: '${t['name']}: ${formatNumber(t['remaining'])}', icon: Icons.event_note_outlined)],
            ),
            const SectionHeader(title: 'My requests'),
            if (requests.isEmpty) const InlineEmpty(icon: Icons.beach_access_outlined, message: 'No leave requests yet.'),
            for (final r in requests)
              Card(
                child: ListTile(
                  title: Text('${r['type']} · ${formatNumber(r['days'])} day${r['days'] == 1 ? '' : 's'}'),
                  subtitle: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${formatDateTime(r['start_date'], withTime: false)} to ${formatDateTime(r['end_date'], withTime: false)}'),
                      if ((r['decision_notes'] ?? '').toString().isNotEmpty) Text('Note: ${r['decision_notes']}'),
                      const SizedBox(height: AppSpacing.xs),
                      StatusPill(label: '${r['status_label']}', tone: toneFor(r['status']?.toString())),
                    ],
                  ),
                  isThreeLine: true,
                  trailing: r['can_withdraw'] == true
                      ? TextButton(
                          onPressed: () async {
                            final ok = await confirmDialog(context, title: 'Withdraw this request?', message: 'Your supervisor and HR will be told.', confirmLabel: 'Withdraw', destructive: true);
                            if (ok && context.mounted) await runWorkspaceAction(context, () => _api.withdrawLeave(intOf(r['id'])), onDone: reload);
                          },
                          child: const Text('Withdraw'),
                        )
                      : null,
                ),
              ),
          ]);
        },
      ),
    );
  }
}

/// The same figures as the cards on the website's My Leave page.
class _LeaveStats extends StatelessWidget {
  const _LeaveStats(this.stats);

  final Map<String, dynamic> stats;

  String _days(dynamic value) {
    final n = doubleOf(value) ?? 0;
    return '${formatNumber(n)} ${n == 1 ? 'day' : 'days'}';
  }

  @override
  Widget build(BuildContext context) {
    final pending = intOf(stats['pending']);
    final approved = intOf(stats['approved']);
    final rejected = intOf(stats['rejected']);
    final left = doubleOf(stats['left']);
    final next = stats['next'] is Map ? stats['next'] as Map : null;
    final onLeave = next?['on_leave'] == true;
    final toCome = (doubleOf(stats['days']) ?? 0) - (doubleOf(stats['days_used']) ?? 0);
    return ResponsiveGrid(children: [
      if (stats['main_type'] != null && left != null)
        StatCard(
          icon: Icons.beach_access,
          value: _days(left),
          label: '${stats['main_type']} left',
          caption: 'This year',
          tone: left <= 0 ? PillTone.danger : PillTone.success,
        ),
      StatCard(
        icon: Icons.hourglass_empty,
        value: '$pending',
        label: 'Awaiting approval',
        caption: pending > 0 ? '${_days(stats['pending_days'])} requested' : 'Nothing waiting',
        accent: StatAccent.at(1),
        tone: pending > 0 ? PillTone.warning : null,
      ),
      StatCard(
        icon: Icons.event_available,
        value: _days(stats['days']),
        label: 'Approved this year',
        caption: '$approved ${approved == 1 ? 'request' : 'requests'}, ${_days(toCome)} to come',
        accent: StatAccent.at(2),
      ),
      StatCard(
        icon: Icons.flight_takeoff,
        value: next == null
            ? 'None'
            : formatDateTime(onLeave ? next['end_date'] : next['start_date'], withTime: false) ?? 'None',
        label: onLeave ? 'On leave until' : 'Next leave',
        caption: next == null ? 'No approved leave ahead' : '${next['type'] ?? 'Leave'}',
        accent: StatAccent.at(3),
      ),
      if (rejected > 0)
        StatCard(
          icon: Icons.cancel_outlined,
          value: '$rejected',
          label: 'Not approved',
          caption: 'See the notes below',
          tone: PillTone.danger,
        ),
    ]);
  }
}

/* ================================================================= approvals */

class LeaveApprovalsScreen extends StatelessWidget {
  const LeaveApprovalsScreen({super.key});

  Future<void> _reject(BuildContext context, Map<String, dynamic> r, Future<void> Function() reload) async {
    final notes = TextEditingController();
    await showFormSheet(
      context,
      title: 'Reject leave',
      submitLabel: 'Reject',
      fields: (context, setState, errors) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('${r['employee']} · ${r['type']}', style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: notes, decoration: const InputDecoration(labelText: 'Reason for the staff member (optional)'), maxLines: 3),
        ],
      ),
      onSubmit: (errors) => submitSheet(context, errors, () => _api.rejectLeave(intOf(r['id']), notes.text), onDone: reload),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Leave to approve')),
      body: WorkspaceLoader(
        load: _api.leaveApprovals,
        builder: (context, data, reload) {
          final requests = listOf(data['requests']);
          return RefreshableList(children: [
            if (requests.isEmpty) const InlineEmpty(icon: Icons.done_all, message: 'No leave is waiting for you.'),
            for (final r in requests)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.md),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${r['employee']}', style: Theme.of(context).textTheme.titleMedium),
                      Text('${r['type']} · ${formatNumber(r['days'])} days · ${formatDateTime(r['start_date'], withTime: false)} to ${formatDateTime(r['end_date'], withTime: false)}'),
                      if ((r['reason'] ?? '').toString().isNotEmpty) Text('Reason: ${r['reason']}'),
                      if (r['has_attachment'] == true) const Text('Has a supporting document (open it on the website).'),
                      const SizedBox(height: AppSpacing.xs),
                      StatusPill(label: '${r['status_label']}', tone: toneFor(r['status']?.toString())),
                      const SizedBox(height: AppSpacing.sm),
                      Wrap(spacing: AppSpacing.sm, children: [
                        FilledButton(
                          onPressed: () => runWorkspaceAction(context, () => _api.approveLeave(intOf(r['id'])), onDone: reload),
                          child: Text('${r['approve_label'] ?? 'Approve'}'),
                        ),
                        OutlinedButton(onPressed: () => _reject(context, r, reload), child: const Text('Reject')),
                      ]),
                    ],
                  ),
                ),
              ),
          ]);
        },
      ),
    );
  }
}

/* ========================================================== exit clearances */

class ExitClearancesScreen extends StatelessWidget {
  const ExitClearancesScreen({super.key});

  Future<void> _sign(BuildContext context, Map<String, dynamic> c, String defaultName, Future<void> Function() reload) async {
    final name = TextEditingController(text: defaultName);
    final remarks = TextEditingController();
    var confirmed = false;
    await showFormSheet(
      context,
      title: 'Sign ${c['area']} clearance',
      submitLabel: 'Sign and send to next',
      fields: (context, setState, errors) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text('${c['staff_member']} · last working day ${formatDateTime(c['last_working_date'], withTime: false) ?? ''}'),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: name, decoration: InputDecoration(labelText: 'Sign with your full name', errorText: errors['signed_name'])),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: remarks, decoration: const InputDecoration(labelText: 'Remarks (optional)'), maxLines: 2),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            value: confirmed,
            onChanged: (v) => setState(() => confirmed = v ?? false),
            title: Text('I confirm nothing is outstanding from ${c['area']} (equipment, money, documents or work handed over).'),
            subtitle: errors['confirm'] == null ? null : Text(errors['confirm']!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          ),
        ],
      ),
      onSubmit: (errors) async {
        if (!confirmed) {
          errors['confirm'] = 'Tick the box to confirm nothing is outstanding.';
          return false;
        }
        return submitSheet(context, errors, () => _api.signClearance(intOf(c['id']), name: name.text, remarks: remarks.text), onDone: reload);
      },
    );
  }

  Future<void> _flag(BuildContext context, Map<String, dynamic> c, Future<void> Function() reload) async {
    final issue = TextEditingController();
    await showFormSheet(
      context,
      title: 'Something is outstanding',
      submitLabel: 'Put on hold',
      fields: (context, setState, errors) => TextField(
        controller: issue,
        maxLines: 4,
        decoration: InputDecoration(labelText: 'What is outstanding?', helperText: 'HR and ${c['staff_member']} will be told.', errorText: errors['issue']),
      ),
      onSubmit: (errors) => submitSheet(context, errors, () => _api.flagClearance(intOf(c['id']), issue.text), onDone: reload),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Exit clearances')),
      body: WorkspaceLoader(
        load: _api.clearances,
        builder: (context, data, reload) {
          final toSign = listOf(data['to_sign']);
          final upcoming = listOf(data['upcoming']);
          final name = data['signed_name']?.toString() ?? '';
          return RefreshableList(children: [
            const SectionHeader(title: 'Waiting for your signature', padding: EdgeInsets.only(bottom: AppSpacing.sm)),
            if (toSign.isEmpty) const InlineEmpty(icon: Icons.done_all, message: 'Nothing to sign right now.'),
            for (final c in toSign)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.md),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${c['staff_member']}', style: Theme.of(context).textTheme.titleMedium),
                      Text('${c['area']} · ${c['exit_type'] ?? ''} · last day ${formatDateTime(c['last_working_date'], withTime: false) ?? ''}'),
                      if (c['status'] == 'blocked') Padding(
                        padding: const EdgeInsets.only(top: AppSpacing.xs),
                        child: StatusPill(label: 'On hold: ${c['remarks'] ?? ''}', tone: PillTone.danger),
                      ),
                      const SizedBox(height: AppSpacing.sm),
                      Wrap(spacing: AppSpacing.xs, runSpacing: AppSpacing.xs, children: [
                        for (final s in listOf(c['route'])) StatusPill(label: '${s['area']}', tone: s['status'] == 'cleared' ? PillTone.success : (s['area'] == c['area'] ? PillTone.brand : PillTone.neutral)),
                      ]),
                      const SizedBox(height: AppSpacing.sm),
                      Wrap(spacing: AppSpacing.sm, children: [
                        FilledButton(onPressed: () => _sign(context, c, name, reload), child: const Text('Sign')),
                        OutlinedButton(onPressed: () => _flag(context, c, reload), child: const Text('Something is outstanding')),
                      ]),
                    ],
                  ),
                ),
              ),
            if (upcoming.isNotEmpty) ...[
              const SectionHeader(title: 'Coming to you'),
              for (final c in upcoming)
                ListTile(
                  title: Text('${c['staff_member']}'),
                  subtitle: Text('Your step: ${c['area']} · now with ${c['now_with'] ?? '-'}'),
                ),
            ],
          ]);
        },
      ),
    );
  }
}

/* ================================================================ complaints */

class ComplaintsScreen extends StatefulWidget {
  const ComplaintsScreen({super.key});

  @override
  State<ComplaintsScreen> createState() => _ComplaintsScreenState();
}

class _ComplaintsScreenState extends State<ComplaintsScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  Map<String, dynamic> _last = const {};

  Future<void> _new() async {
    final recipients = listOf(_last['recipients']);
    final categories = (_last['categories'] as List? ?? const []).map((e) => '$e').toList();
    var recipient = recipients.isEmpty ? 'hr' : '${recipients.first['key']}';
    String? category;
    String? file;
    final subject = TextEditingController();
    final details = TextEditingController();

    await showFormSheet(
      context,
      title: 'New complaint',
      submitLabel: 'Send complaint',
      fields: (context, setState, errors) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const NoticeCard(
            icon: Icons.lock_outline,
            message: 'A complaint to HR is read by the HR team. A complaint to the Executive Director is read only by them, not by HR.',
          ),
          const SizedBox(height: AppSpacing.md),
          DropdownButtonFormField<String>(
            initialValue: recipient,
            decoration: InputDecoration(labelText: 'Send to', errorText: errors['recipient']),
            items: [for (final r in recipients) DropdownMenuItem(value: '${r['key']}', child: Text('${r['label']}'))],
            onChanged: (v) => setState(() => recipient = v ?? recipient),
          ),
          const SizedBox(height: AppSpacing.md),
          DropdownButtonFormField<String>(
            initialValue: category,
            isExpanded: true,
            decoration: InputDecoration(labelText: 'Category', errorText: errors['category']),
            items: [for (final c in categories) DropdownMenuItem(value: c, child: Text(c))],
            onChanged: (v) => setState(() => category = v),
          ),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: subject, decoration: InputDecoration(labelText: 'Subject', errorText: errors['subject'])),
          const SizedBox(height: AppSpacing.md),
          TextField(
            controller: details,
            maxLines: 6,
            decoration: InputDecoration(labelText: 'What happened?', helperText: 'When and where, who was involved, and any witnesses.', errorText: errors['details']),
          ),
          const SizedBox(height: AppSpacing.md),
          AttachmentPicker(path: file, errorText: errors['attachment'], onChanged: (p) => setState(() => file = p)),
        ],
      ),
      onSubmit: (errors) async {
        if (category == null) {
          errors['category'] = 'Choose a category.';
          return false;
        }
        return submitSheet(
          context,
          errors,
          () => _api.sendComplaint(recipient: recipient, category: category!, subject: subject.text, details: details.text, attachmentPath: file),
          onDone: () async => _loader.currentState?.reload(),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('My complaints')),
      floatingActionButton: FloatingActionButton.extended(onPressed: _new, icon: const Icon(Icons.add_comment_outlined), label: const Text('New complaint')),
      body: WorkspaceLoader(
        key: _loader,
        load: () async => _last = await _api.complaints(),
        builder: (context, data, reload) {
          final complaints = listOf(data['complaints']);
          return RefreshableList(children: [
            if (complaints.isEmpty) const InlineEmpty(icon: Icons.forum_outlined, message: "You haven't raised any complaints."),
            for (final c in complaints)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.md),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(children: [
                        Expanded(child: Text('${c['subject']}', style: Theme.of(context).textTheme.titleMedium)),
                        StatusPill(label: '${c['status_label']}', tone: toneFor(c['status']?.toString())),
                      ]),
                      Text('${c['reference']} · To the ${c['recipient']} · ${c['category']} · ${formatDateTime(c['created_at'], withTime: false) ?? ''}', style: Theme.of(context).textTheme.bodySmall),
                      const SizedBox(height: AppSpacing.xs),
                      Text('${c['details']}'),
                      if ((c['response'] ?? '').toString().isNotEmpty) ...[
                        const SizedBox(height: AppSpacing.sm),
                        NoticeCard(icon: Icons.reply, title: 'Response${c['responder'] != null ? ' from ${c['responder']}' : ''}', message: '${c['response']}'),
                      ],
                    ],
                  ),
                ),
              ),
          ]);
        },
      ),
    );
  }
}

/* ========================================================= documents to sign */

class DocumentsToSignScreen extends StatelessWidget {
  const DocumentsToSignScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Documents to sign')),
      body: WorkspaceLoader(
        load: _api.documentsToSign,
        builder: (context, data, reload) {
          final docs = listOf(data['documents']);
          return RefreshableList(children: [
            const NoticeCard(icon: Icons.open_in_browser, message: 'Documents open on the website, where you review and sign them. You stay signed in.'),
            const SizedBox(height: AppSpacing.md),
            if (docs.isEmpty) const InlineEmpty(icon: Icons.draw_outlined, message: 'Nothing is waiting for your signature.'),
            for (final d in docs)
              Card(
                child: ListTile(
                  leading: const Icon(Icons.picture_as_pdf_outlined),
                  title: Text('${d['title']}'),
                  subtitle: Text([
                    'From ${d['sender'] ?? '-'}',
                    if (d['action'] != null) '${d['action']}',
                    if (d['due_date'] != null) '${d['overdue'] == true ? 'Overdue' : 'Due'} ${formatDateTime(d['due_date'], withTime: false)}',
                  ].join(' · ')),
                  trailing: const Icon(Icons.open_in_new),
                  onTap: () => openWebsite(context, d['path']?.toString()),
                ),
              ),
          ]);
        },
      ),
    );
  }
}
