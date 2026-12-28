import 'dart:async';

import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/network/app_exception.dart';
import '../core/theme/app_theme.dart';
import '../services/workspace_api.dart';
import '../widgets/feedback.dart';
import '../widgets/state_views.dart';
import 'workspace_widgets.dart';

WorkspaceApi get _api => WorkspaceApi.instance;

/// The app screen for a weekly report link of the website, or null.
Widget? weeklyReportScreenFor(String? path) {
  final match = RegExp(r'^/staff/weekly-reports/(\d+)$').firstMatch(Uri.tryParse(path ?? '')?.path ?? '');
  return match == null ? null : WeeklyReportScreen(id: int.parse(match.group(1)!));
}

String _text(dynamic value) => value?.toString().trim() ?? '';

/// 12.0 as "12", 7.50 as "7.5", nothing as an empty text.
String _number(dynamic value) {
  final number = doubleOf(value);
  return number == null ? '' : number.toStringAsFixed(2).replaceFirst(RegExp(r'\.?0+$'), '');
}

String _date(dynamic value) => formatDateTime(value, withTime: false) ?? '';

PillTone _reportTone(String? state) => switch (state) {
      'accepted' => PillTone.success,
      'submitted' => PillTone.warning,
      'returned' || 'overdue' => PillTone.danger,
      _ => PillTone.neutral,
    };

Map<String, dynamic> _report(Map<String, dynamic> data) =>
    data['report'] is Map ? Map<String, dynamic>.from(data['report'] as Map) : const {};

/// The week shown, with buttons for the week before and after.
class _WeekBar extends StatelessWidget {
  const _WeekBar({required this.week, required this.range, required this.onWeek});

  final String week;
  final String range;
  final ValueChanged<String> onWeek;

  @override
  Widget build(BuildContext context) {
    final monday = DateTime.tryParse(week) ?? DateTime.now();
    void go(int days) => onWeek(apiDate(DateTime(monday.year, monday.month, monday.day + days)));
    return Row(children: [
      IconButton(tooltip: 'Week before', onPressed: () => go(-7), icon: const Icon(Icons.chevron_left)),
      Expanded(child: Text(range, textAlign: TextAlign.center, style: Theme.of(context).textTheme.titleMedium)),
      IconButton(tooltip: 'Week after', onPressed: () => go(7), icon: const Icon(Icons.chevron_right)),
    ]);
  }
}

class _Labelled extends StatelessWidget {
  const _Labelled(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    if (value.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.sm),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: Theme.of(context).textTheme.labelMedium?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
        Text(value),
      ]),
    );
  }
}

class _ItemCard extends StatelessWidget {
  const _ItemCard({required this.item, this.future = false, this.onEdit});

  final Map<String, dynamic> item;
  final bool future;
  final VoidCallback? onEdit;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final leftOut = item['left_out'] == true;
    final result = _number(item['achieved_value']);
    final hours = _number(item['estimated_hours']);
    final evidencePath = item['evidence_path']?.toString();
    final missing = onEdit != null && !future && !leftOut && _text(item['achievement']).isEmpty;
    return Card(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onEdit,
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.lg),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(child: Text(_text(item['title']), style: Theme.of(context).textTheme.titleMedium)),
              if (onEdit != null) Icon(Icons.edit_outlined, size: 20, color: scheme.primary, semanticLabel: 'Edit'),
            ]),
            const SizedBox(height: AppSpacing.xs),
            Text(_text(item['kpi']).isEmpty ? 'Not linked to a KPI' : 'KPI: ${item['kpi']}', style: TextStyle(color: scheme.onSurfaceVariant)),
            const SizedBox(height: AppSpacing.sm),
            Wrap(spacing: AppSpacing.sm, runSpacing: AppSpacing.xs, children: [
              if (leftOut)
                const StatusPill(label: 'Left out of the report', tone: PillTone.neutral)
              else ...[
                StatusPill(label: _text(item['status_label']), tone: toneFor(item['status']?.toString())),
                if (missing) const StatusPill(label: 'Add what was achieved', tone: PillTone.warning),
              ],
            ]),
            if (!leftOut) ...[
              _Labelled('Expected deliverable', _text(item['deliverable'])),
              _Labelled('Estimated hours', hours),
              _Labelled('What was achieved', _text(item['achievement'])),
              if (result.isNotEmpty) _Labelled(_text(item['result_label']), '$result ${_text(item['unit'])}'.trim()),
              _Labelled('Evidence', _text(item['evidence'])),
              if (evidencePath != null)
                TextButton.icon(
                  onPressed: () => openWebsite(context, evidencePath),
                  icon: const Icon(Icons.attach_file, size: 18),
                  label: Text(_text(item['evidence_name']).isEmpty ? 'Evidence file' : _text(item['evidence_name']), overflow: TextOverflow.ellipsis),
                ),
            ],
          ]),
        ),
      ),
    );
  }
}

/// Status, review comment, activities and texts of a report nobody is editing.
List<Widget> _readOnly(BuildContext context, Map<String, dynamic> report) {
  final items = listOf(report['items']);
  final texts = {
    'Priorities for the week': _text(report['priorities']),
    'Challenges': _text(report['challenges']),
    'Solutions tried or proposed': _text(report['solutions']),
    'Support needed': _text(report['support_needed']),
  }..removeWhere((_, value) => value.isEmpty);
  return [
    if (texts.isNotEmpty)
      Card(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.lg, AppSpacing.sm, AppSpacing.lg, AppSpacing.lg),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            for (final e in texts.entries) _Labelled(e.key, e.value),
          ]),
        ),
      ),
    const SectionHeader(title: 'Activities'),
    if (items.isEmpty) const InlineEmpty(icon: Icons.event_note_outlined, message: 'No activities in this report.'),
    for (final item in items) _ItemCard(item: item),
  ];
}

Widget _statusLine(Map<String, dynamic> report) => Wrap(spacing: AppSpacing.sm, runSpacing: AppSpacing.xs, children: [
      StatusPill(label: _text(report['status_label']), tone: _reportTone(report['status']?.toString())),
      if (report['late'] == true) const StatusPill(label: 'Submitted late', tone: PillTone.warning),
    ]);

Widget _comment(Map<String, dynamic> report) => _text(report['review_comment']).isEmpty
    ? const SizedBox.shrink()
    : Padding(
        padding: const EdgeInsets.only(top: AppSpacing.md),
        child: NoticeCard(
          icon: Icons.comment_outlined,
          title: _text(report['reviewer']).isEmpty ? 'Reviewer' : _text(report['reviewer']),
          message: _text(report['review_comment']),
        ),
      );

/* ================================================================= my report */

class MyWeeklyReportScreen extends StatefulWidget {
  const MyWeeklyReportScreen({super.key, this.week});

  /// Any day of the week to open; this week when null.
  final String? week;

  @override
  State<MyWeeklyReportScreen> createState() => _MyWeeklyReportScreenState();
}

class _MyWeeklyReportScreenState extends State<MyWeeklyReportScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  late String? _week = widget.week;
  bool _sending = false;

  Future<void> _reload() async => _loader.currentState?.reload();

  void _setWeek(String week) {
    setState(() => _week = week);
    _reload();
  }

  Future<void> _submit(String week, String reviewers) async {
    final confirmed = await confirmDialog(
      context,
      title: 'Submit this report?',
      message: '${reviewers.isEmpty ? 'Your supervisor' : reviewers} will be asked to review it.',
      confirmLabel: 'Submit',
    );
    if (!confirmed || !mounted) return;
    setState(() => _sending = true);
    try {
      final result = await _api.submitWeeklyReport(week);
      if (mounted) showAppSnackBar(context, WorkspaceApi.message(result));
    } catch (error) {
      if (!mounted) return;
      final problem = AppException.from(error);
      // The list of what is missing can be too long for a snack bar.
      if (problem.kind == AppErrorKind.validation) {
        await showDialog<void>(
          context: context,
          builder: (context) => AlertDialog(
            title: const Text('Not ready to submit'),
            content: SingleChildScrollView(child: Text(problem.message)),
            actions: [TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('OK'))],
          ),
        );
      } else {
        showErrorSnackBar(context, error);
      }
    }
    if (!mounted) return;
    setState(() => _sending = false);
    await _reload();
  }

  Future<void> _editTexts(Map<String, dynamic> report) {
    final future = report['future'] == true;
    final labels = {
      'priorities': 'Priorities for the week',
      if (!future) ...{
        'challenges': 'Challenges',
        'solutions': 'Solutions tried or proposed',
        'support_needed': 'Support needed from my supervisor',
      },
    };
    final fields = {for (final key in labels.keys) key: TextEditingController(text: _text(report[key]))};
    return showFormSheet(
      context,
      title: future ? 'Priorities' : 'Priorities and challenges',
      submitLabel: 'Save',
      fields: (context, setState, errors) => Column(children: [
        for (final e in labels.entries)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.md),
            child: TextField(
              controller: fields[e.key],
              maxLines: 3,
              textCapitalization: TextCapitalization.sentences,
              decoration: InputDecoration(labelText: e.value, errorText: errors[e.key], errorMaxLines: 3),
            ),
          ),
      ]),
      onSubmit: (errors) => submitSheet(
        context,
        errors,
        () => _api.saveWeeklyReport('${report['week']}', {for (final e in fields.entries) e.key: e.value.text.trim()}),
        onDone: _reload,
      ),
    );
  }

  Future<void> _editItem(Map<String, dynamic> report, Map<String, dynamic> item) {
    final future = report['future'] == true;
    final id = intOf(item['task_id']);
    final deliverable = TextEditingController(text: _text(item['deliverable']));
    final hours = TextEditingController(text: _number(item['estimated_hours']));
    final achievement = TextEditingController(text: _text(item['achievement']));
    final result = TextEditingController(text: _number(item['achieved_value']));
    final evidence = TextEditingController(text: _text(item['evidence']));
    var status = '${item['status']}';
    var leftOut = item['left_out'] == true;
    String? file;

    return showFormSheet(
      context,
      title: _text(item['title']),
      submitLabel: 'Save activity',
      fields: (context, setState, errors) {
        String? error(String key) => errors['items.$id.$key'];
        Widget input(TextEditingController controller, String label, String key, {int lines = 1, bool number = false, String? helper}) => Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.md),
              child: TextField(
                controller: controller,
                maxLines: lines,
                keyboardType: number ? const TextInputType.numberWithOptions(decimal: true) : null,
                textCapitalization: TextCapitalization.sentences,
                decoration: InputDecoration(labelText: label, helperText: helper, helperMaxLines: 3, errorText: error(key), errorMaxLines: 3),
              ),
            );
        final unit = _text(item['unit']);
        return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Leave out of the report'),
            value: leftOut,
            onChanged: (v) => setState(() => leftOut = v),
          ),
          if (!leftOut) ...[
            const SizedBox(height: AppSpacing.sm),
            input(deliverable, 'Expected deliverable', 'deliverable'),
            input(hours, 'Estimated hours', 'estimated_hours', number: true),
            if (!future) ...[
              DropdownButtonFormField<String>(
                initialValue: status,
                isExpanded: true,
                decoration: InputDecoration(labelText: 'Status', errorText: error('task_status')),
                items: const [
                  DropdownMenuItem(value: 'not_started', child: Text('Not started')),
                  DropdownMenuItem(value: 'in_progress', child: Text('In progress')),
                  DropdownMenuItem(value: 'completed', child: Text('Done')),
                ],
                onChanged: (v) => status = v ?? status,
              ),
              const SizedBox(height: AppSpacing.md),
              input(achievement, 'What was achieved, or why it was not done', 'achievement', lines: 3),
              if (item['countable'] == true)
                input(result, '${_text(item['result_label'])}${unit.isEmpty ? '' : ' ($unit)'}', 'achieved_value',
                    number: true, helper: 'Counts towards the KPI once the report is accepted.'),
              input(evidence, 'Evidence', 'evidence', helper: 'A link, or where it can be found. A result needs evidence.'),
              if (_text(item['evidence_name']).isNotEmpty && file == null)
                Padding(padding: const EdgeInsets.only(bottom: AppSpacing.sm), child: Text('Attached: ${item['evidence_name']}. A new file replaces it.')),
              AttachmentPicker(label: 'Evidence file', path: file, errorText: error('file'), onChanged: (p) => setState(() => file = p)),
            ],
          ],
        ]);
      },
      onSubmit: (errors) => submitSheet(
        context,
        errors,
        () => _api.saveWeeklyActivity(
          '${report['week']}',
          id,
          {
            'left_out': leftOut ? 1 : 0,
            'deliverable': deliverable.text.trim(),
            'estimated_hours': hours.text.trim().replaceAll(',', '.'),
            if (!future) ...{
              'task_status': status,
              'achievement': achievement.text.trim(),
              'achieved_value': item['countable'] == true ? result.text.trim().replaceAll(',', '.') : '',
              'evidence': evidence.text.trim(),
            },
          },
          filePath: leftOut ? null : file,
        ),
        onDone: _reload,
      ),
    );
  }

  Future<void> _addActivity(Map<String, dynamic> report, List<Map<String, dynamic>> kpis) {
    final title = TextEditingController();
    DateTime? due = DateTime.tryParse('${report['due']}');
    String? kpi;
    return showFormSheet(
      context,
      title: 'Add activity',
      submitLabel: 'Add activity',
      fields: (context, setState, errors) => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const Text('It is also added to My tasks.'),
        const SizedBox(height: AppSpacing.md),
        TextField(controller: title, textCapitalization: TextCapitalization.sentences, decoration: InputDecoration(labelText: 'Activity', errorText: errors['title'])),
        const SizedBox(height: AppSpacing.md),
        if (kpis.isNotEmpty) ...[
          DropdownButtonFormField<String?>(
            initialValue: kpi,
            isExpanded: true,
            decoration: InputDecoration(labelText: 'KPI (optional)', errorText: errors['kpi']),
            items: [
              const DropdownMenuItem<String?>(value: null, child: Text('Not linked to a KPI')),
              for (final k in kpis) DropdownMenuItem<String?>(value: k['key']?.toString(), child: Text('${k['title']}', overflow: TextOverflow.ellipsis)),
            ],
            onChanged: (v) => kpi = v,
          ),
          const SizedBox(height: AppSpacing.md),
        ],
        DateField(label: 'Due date', value: due, errorText: errors['due_date'], onChanged: (d) => setState(() => due = d)),
      ]),
      onSubmit: (errors) => submitSheet(
        context,
        errors,
        () => _api.addTask({'title': title.text.trim(), if (due != null) 'due_date': apiDate(due!), 'priority': 'medium', if (kpi != null) 'kpi': kpi}),
        onDone: _reload,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Weekly report')),
      body: WorkspaceLoader(
        key: _loader,
        load: () => _api.weeklyReport(week: _week),
        builder: (context, data, reload) {
          final report = _report(data);
          final week = '${report['week']}';
          final editable = report['editable'] == true;
          final future = report['future'] == true;
          final reviewers = _text(data['reviewers']);
          final items = listOf(report['items']);
          return RefreshableList(children: [
            _WeekBar(week: week, range: _text(report['range']), onWeek: _setWeek),
            const SizedBox(height: AppSpacing.sm),
            _statusLine(report),
            const SizedBox(height: AppSpacing.sm),
            Text('Due by the end of ${_date(report['due'])}. ${reviewers.isEmpty ? 'Ask HR to set your supervisor.' : 'Reviewed by $reviewers.'}',
                style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant)),
            _comment(report),
            if (data['can_review'] == true)
              Align(
                alignment: Alignment.centerLeft,
                child: TextButton.icon(
                  onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const TeamWeeklyReportsScreen())),
                  icon: const Icon(Icons.groups_outlined),
                  label: const Text('Reports of my team'),
                ),
              ),
            _Targets(targets: listOf(data['targets'])),
            if (!editable) ...[
              const SizedBox(height: AppSpacing.md),
              ..._readOnly(context, report),
              if (report['status'] == 'submitted')
                OutlinedButton(
                  onPressed: () => runWorkspaceAction(context, () => _api.withdrawWeeklyReport(intOf(report['id'])), onDone: reload),
                  child: const Text('Take back to change'),
                ),
            ] else ...[
              const SizedBox(height: AppSpacing.md),
              Card(
                child: ListTile(
                  leading: const Icon(Icons.flag_outlined),
                  title: Text(future ? 'Priorities' : 'Priorities and challenges'),
                  subtitle: Text(
                    [for (final key in const ['priorities', 'challenges', 'solutions', 'support_needed']) _text(report[key])].where((t) => t.isNotEmpty).join('\n').ifEmpty('Nothing written yet'),
                    maxLines: 4,
                    overflow: TextOverflow.ellipsis,
                  ),
                  trailing: const Icon(Icons.edit_outlined, semanticLabel: 'Edit'),
                  onTap: () => _editTexts(report),
                ),
              ),
              SectionHeader(title: 'Activities', actionLabel: 'Add activity', onAction: () => _addActivity(report, listOf(data['kpis']))),
              if (items.isEmpty) const InlineEmpty(icon: Icons.event_note_outlined, message: 'No tasks for this week yet. Add an activity to start your plan.'),
              for (final item in items) _ItemCard(item: item, future: future, onEdit: item['editable'] == true ? () => _editItem(report, item) : null),
              const SizedBox(height: AppSpacing.md),
              if (future)
                const NoticeCard(icon: Icons.info_outline, message: 'This is your plan. The report can be submitted once the week starts.')
              else
                FilledButton.icon(
                  onPressed: _sending ? null : () => _submit(week, reviewers),
                  icon: const Icon(Icons.send_outlined),
                  label: const Text('Submit report'),
                ),
            ],
          ]);
        },
      ),
    );
  }
}

extension on String {
  String ifEmpty(String other) => isEmpty ? other : this;
}

class _Targets extends StatelessWidget {
  const _Targets({required this.targets});

  final List<Map<String, dynamic>> targets;

  static String _of(dynamic pair) {
    if (pair is! Map || doubleOf(pair['target']) == null && doubleOf(pair['achieved']) == null) return 'no target';
    final target = _number(pair['target']);
    return '${_number(pair['achieved'] ?? 0)} of ${target.isEmpty ? '-' : target}';
  }

  @override
  Widget build(BuildContext context) {
    if (targets.isEmpty) return const SizedBox.shrink();
    return Card(
      margin: const EdgeInsets.only(top: AppSpacing.md),
      clipBehavior: Clip.antiAlias,
      child: ExpansionTile(
        leading: const Icon(Icons.track_changes_outlined),
        title: const Text('My targets'),
        subtitle: const Text('Only accepted reports are counted'),
        childrenPadding: const EdgeInsets.fromLTRB(AppSpacing.lg, 0, AppSpacing.lg, AppSpacing.lg),
        children: [
          for (final t in targets)
            Padding(
              padding: const EdgeInsets.only(top: AppSpacing.sm),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                Text('${t['title']}${_text(t['unit']).isEmpty ? '' : ' (${t['unit']})'}', style: const TextStyle(fontWeight: FontWeight.w600)),
                Text('Month: ${_of(t['month'])} · Quarter: ${_of(t['quarter'])} · Overall: ${_of(t['overall'])}'),
                const SizedBox(height: AppSpacing.xs),
                LinearProgressIndicator(value: ((doubleOf(t['percent']) ?? 0) / 100).clamp(0, 1), semanticsLabel: '${t['title']}, overall'),
              ]),
            ),
        ],
      ),
    );
  }
}

/* ================================================================ one report */

/// One submitted report: its writer reads it, their supervisor reviews it.
class WeeklyReportScreen extends StatefulWidget {
  const WeeklyReportScreen({super.key, required this.id});

  final int id;

  @override
  State<WeeklyReportScreen> createState() => _WeeklyReportScreenState();
}

class _WeeklyReportScreenState extends State<WeeklyReportScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();

  Future<void> _reload() async => _loader.currentState?.reload();

  Future<void> _review(Map<String, dynamic> report, {required bool accept}) {
    final comment = TextEditingController();
    return showFormSheet(
      context,
      title: accept ? 'Accept this report?' : 'Return for changes',
      submitLabel: accept ? 'Accept report' : 'Return report',
      fields: (context, setState, errors) => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(accept
            ? 'Its results are added to the KPIs of ${report['name']}.'
            : report['status'] == 'accepted'
                ? 'Its results stop counting towards the KPIs until it is accepted again.'
                : '${report['name']} can change it and submit it again.'),
        const SizedBox(height: AppSpacing.md),
        TextField(
          controller: comment,
          maxLines: 3,
          textCapitalization: TextCapitalization.sentences,
          decoration: InputDecoration(labelText: accept ? 'Comment (optional)' : 'What should change', errorText: errors['review_comment'], errorMaxLines: 3),
        ),
      ]),
      onSubmit: (errors) => submitSheet(
        context,
        errors,
        () => _api.reviewWeeklyReport(widget.id, accept: accept, comment: comment.text),
        onDone: _reload,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Weekly report')),
      body: WorkspaceLoader(
        key: _loader,
        load: () => _api.weeklyReportById(widget.id),
        builder: (context, data, reload) {
          final report = _report(data);
          return RefreshableList(children: [
            Text(_text(report['name']), style: Theme.of(context).textTheme.titleLarge),
            Text(_text(report['range'])),
            const SizedBox(height: AppSpacing.sm),
            _statusLine(report),
            _comment(report),
            const SizedBox(height: AppSpacing.md),
            ..._readOnly(context, report),
            const SizedBox(height: AppSpacing.md),
            if (report['mine'] == true && (report['editable'] == true || report['status'] == 'submitted'))
              FilledButton(
                onPressed: () => Navigator.of(context)
                    .push(MaterialPageRoute(builder: (_) => MyWeeklyReportScreen(week: '${report['week']}')))
                    .then((_) => _reload()),
                child: const Text('Open my report'),
              ),
            if (report['can_accept'] == true) FilledButton(onPressed: () => _review(report, accept: true), child: const Text('Accept')),
            if (report['can_return'] == true) ...[
              const SizedBox(height: AppSpacing.sm),
              OutlinedButton(onPressed: () => _review(report, accept: false), child: const Text('Return for changes')),
            ],
          ]);
        },
      ),
    );
  }
}

/* ====================================================================== team */

/// Who has reported for a week, for the person who reviews them.
class TeamWeeklyReportsScreen extends StatefulWidget {
  const TeamWeeklyReportsScreen({super.key});

  @override
  State<TeamWeeklyReportsScreen> createState() => _TeamWeeklyReportsScreenState();
}

class _TeamWeeklyReportsScreenState extends State<TeamWeeklyReportsScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  String? _week;

  Future<void> _reload() async => _loader.currentState?.reload();

  void _open(dynamic id) =>
      unawaited(Navigator.of(context).push(MaterialPageRoute(builder: (_) => WeeklyReportScreen(id: intOf(id)))).then((_) => _reload()));

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Team weekly reports')),
      body: WorkspaceLoader(
        key: _loader,
        load: () => _api.teamWeeklyReports(week: _week),
        builder: (context, data, reload) {
          final people = listOf(data['people']);
          final older = listOf(data['older']);
          return RefreshableList(children: [
            _WeekBar(
              week: '${data['week']}',
              range: _text(data['range']),
              onWeek: (week) {
                setState(() => _week = week);
                _reload();
              },
            ),
            const SizedBox(height: AppSpacing.sm),
            if (people.isEmpty) const InlineEmpty(icon: Icons.groups_outlined, message: 'Nobody in your team has to report.'),
            for (final p in people)
              Card(
                margin: const EdgeInsets.only(bottom: AppSpacing.sm),
                child: ListTile(
                  title: Text(_text(p['name'])),
                  subtitle: Padding(
                    padding: const EdgeInsets.only(top: AppSpacing.xs),
                    child: Wrap(spacing: AppSpacing.sm, runSpacing: AppSpacing.xs, children: [
                      StatusPill(label: _text(p['state_label']), tone: _reportTone(p['state']?.toString())),
                      if (p['late'] == true) const StatusPill(label: 'Submitted late', tone: PillTone.warning),
                    ]),
                  ),
                  trailing: p['report_id'] == null ? null : const Icon(Icons.chevron_right),
                  onTap: p['report_id'] == null ? null : () => _open(p['report_id']),
                ),
              ),
            if (older.isNotEmpty) ...[
              const SectionHeader(title: 'Other weeks waiting for you'),
              for (final r in older)
                Card(
                  margin: const EdgeInsets.only(bottom: AppSpacing.sm),
                  child: ListTile(
                    title: Text(_text(r['name'])),
                    subtitle: Text(_text(r['range'])),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => _open(r['report_id']),
                  ),
                ),
            ],
          ]);
        },
      ),
    );
  }
}
