import 'dart:async';

import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/theme/app_theme.dart';
import '../services/workspace_api.dart';
import '../widgets/feedback.dart';
import '../widgets/progress_widgets.dart';
import '../widgets/state_views.dart';
import 'workspace_widgets.dart';

WorkspaceApi get _api => WorkspaceApi.instance;

String _weight(dynamic value) => '${(doubleOf(value) ?? 0).toStringAsFixed(2).replaceFirst(RegExp(r'\.?0+$'), '')}%';

/// The KPI form, for one's own KPI or a staff member's. [save] sends it.
Future<void> _editKpi(
  BuildContext context, {
  Map<String, dynamic>? kpi,
  required String title,
  String? note,
  required Future<Map<String, dynamic>> Function(Map<String, dynamic> fields) save,
  required Future<void> Function() onDone,
}) {
  TextEditingController field(String key) => TextEditingController(text: '${kpi?[key] ?? ''}');
  final kra = field('kra');
  final name = field('title');
  final description = field('description');
  final method = field('measurement_method');
  final target = field('target');
  final unit = field('unit');
  final weight = TextEditingController(text: kpi == null ? '' : _weight(kpi['weight']).replaceAll('%', ''));

  return showFormSheet(
    context,
    title: title,
    submitLabel: 'Save KPI',
    fields: (context, setState, errors) {
      Widget input(TextEditingController controller, String label, String key,
              {int lines = 1, bool number = false, String? helper}) =>
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.md),
            child: TextField(
              controller: controller,
              maxLines: lines,
              keyboardType: number ? const TextInputType.numberWithOptions(decimal: true) : null,
              textCapitalization: TextCapitalization.sentences,
              decoration: InputDecoration(
                labelText: label,
                helperText: helper,
                helperMaxLines: 3,
                errorText: errors[key],
                errorMaxLines: 3,
              ),
            ),
          );
      return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        if (note != null) Padding(padding: const EdgeInsets.only(bottom: AppSpacing.lg), child: Text(note)),
        input(kra, 'Key result area', 'kra', helper: 'KPIs with the same area are grouped together.'),
        input(name, 'KPI', 'title'),
        input(target, 'Target (optional)', 'target'),
        input(unit, 'Unit (optional)', 'unit', helper: 'For example: reports, people, %'),
        input(weight, 'Weight %', 'weight', number: true, helper: 'All KPIs together should add up to 100%.'),
        input(method, 'How it is measured (optional)', 'measurement_method'),
        input(description, 'Details (optional)', 'description', lines: 3),
      ]);
    },
    onSubmit: (errors) => submitSheet(
      context,
      errors,
      () => save({
        'kra': kra.text.trim(),
        'title': name.text.trim(),
        'description': description.text.trim(),
        'measurement_method': method.text.trim(),
        'target': target.text.trim(),
        'unit': unit.text.trim(),
        'weight': weight.text.trim().replaceAll(',', '.'),
      }),
      onDone: onDone,
    ),
  );
}

/// KPIs grouped by key result area, with the plan's total weight.
List<Widget> _plan(
  BuildContext context,
  Map<String, dynamic> data, {
  required String emptyMessage,
  required ValueChanged<Map<String, dynamic>> onEdit,
  required ValueChanged<Map<String, dynamic>> onDelete,
  required bool Function(Map<String, dynamic>) canDelete,
}) {
  final kpis = listOf(data['kpis']);
  final contract = data['contract'];
  final total = doubleOf(data['total_weight']) ?? 0;
  final balanced = (total - 100).abs() < 0.01;
  final groups = <String, List<Map<String, dynamic>>>{};
  for (final k in kpis) {
    groups.putIfAbsent('${k['kra']}', () => []).add(k);
  }
  final start = contract is Map ? formatDateTime(contract['start_date'], withTime: false) : null;
  final end = contract is Map ? formatDateTime(contract['end_date'], withTime: false) : null;

  return [
    if (start != null)
      Text('Contract: $start to ${end ?? 'open'}',
          style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant)),
    if (kpis.isNotEmpty) ...[
      const SizedBox(height: AppSpacing.sm),
      Align(
        alignment: Alignment.centerLeft,
        child: StatusPill(
          label: balanced ? 'Total weight 100%' : 'Total weight ${_weight(total)}, should be 100%',
          tone: balanced ? PillTone.success : PillTone.warning,
        ),
      ),
    ],
    if (kpis.isEmpty) InlineEmpty(icon: Icons.track_changes, message: emptyMessage),
    for (final group in groups.entries) ...[
      SectionHeader(title: group.key),
      for (final k in group.value)
        _KpiCard(kpi: k, onEdit: () => onEdit(k), onDelete: canDelete(k) ? () => onDelete(k) : null),
    ],
  ];
}

class _KpiCard extends StatelessWidget {
  const _KpiCard({required this.kpi, required this.onEdit, this.onDelete});

  final Map<String, dynamic> kpi;
  final VoidCallback onEdit;
  final VoidCallback? onDelete;

  @override
  Widget build(BuildContext context) {
    final muted = Theme.of(context).colorScheme.onSurfaceVariant;
    final status = '${kpi['status']}';
    final comment = '${kpi['review_comment'] ?? ''}';
    final description = '${kpi['description'] ?? ''}';
    return Card(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: ListTile(
        contentPadding: const EdgeInsets.fromLTRB(AppSpacing.lg, AppSpacing.sm, AppSpacing.xs, AppSpacing.sm),
        title: Text('${kpi['title']}'),
        subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          _KpiFacts(kpi),
          if (description.isNotEmpty) Text(description, style: TextStyle(color: muted)),
          const SizedBox(height: AppSpacing.xs),
          StatusPill(
            label: switch (status) {
              'submitted' => 'Waiting for approval',
              'returned' => 'Returned for changes',
              _ => humanise(status),
            },
            tone: switch (status) {
              'approved' => PillTone.success,
              'submitted' => PillTone.warning,
              'returned' => PillTone.danger,
              _ => PillTone.neutral,
            },
          ),
          if (status == 'returned' && comment.isNotEmpty)
            Padding(padding: const EdgeInsets.only(top: AppSpacing.xs), child: Text('Reviewer: $comment')),
        ]),
        trailing: PopupMenuButton<String>(
          tooltip: 'KPI actions',
          onSelected: (v) => v == 'edit' ? onEdit() : onDelete?.call(),
          itemBuilder: (_) => [
            const PopupMenuItem(value: 'edit', child: Text('Edit')),
            if (onDelete != null) const PopupMenuItem(value: 'delete', child: Text('Remove')),
          ],
        ),
        onTap: onEdit,
      ),
    );
  }
}

/// "Weight 40% · Target 12 reports"
class _KpiFacts extends StatelessWidget {
  const _KpiFacts(this.kpi);

  final Map<String, dynamic> kpi;

  @override
  Widget build(BuildContext context) {
    final target = [kpi['target'], kpi['unit']].where((v) => v != null && '$v'.isNotEmpty).join(' ');
    return Text([
      'Weight ${_weight(kpi['weight'])}',
      if (target.isNotEmpty) 'Target $target',
      if ('${kpi['measurement_method'] ?? ''}'.isNotEmpty) '${kpi['measurement_method']}',
    ].join(' · '));
  }
}

/* =================================================================== my KPIs */

/// Staff plan their own KPIs and send them for approval; supervisors also
/// find their team's submitted KPIs here.
class MyKpisScreen extends StatefulWidget {
  const MyKpisScreen({super.key});

  @override
  State<MyKpisScreen> createState() => _MyKpisScreenState();
}

class _MyKpisScreenState extends State<MyKpisScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  bool _hasRecord = false;

  /// The Executive Director: the Board Chair approves, and nobody else sees them.
  bool _boardApproval = false;

  Future<Map<String, dynamic>> _load() async {
    final data = await _api.kpis();
    if (mounted) {
      setState(() {
        _hasRecord = data['has_staff_record'] == true;
        _boardApproval = data['board_approval'] == true;
      });
    }
    return data;
  }

  Future<void> _reload() async => _loader.currentState?.reload();

  Future<void> _edit([Map<String, dynamic>? kpi]) => _editKpi(
        context,
        kpi: kpi,
        title: kpi == null ? 'Add a KPI' : 'Edit KPI',
        note: kpi?['status'] == 'approved' || kpi?['status'] == 'submitted'
            ? 'Saving moves this KPI back to draft, so you will need to submit it again.'
            : null,
        save: (fields) => kpi == null ? _api.addKpi(fields) : _api.updateKpi(intOf(kpi['id']), fields),
        onDone: _reload,
      );

  Future<void> _delete(Map<String, dynamic> kpi) async {
    final confirmed = await confirmDialog(context,
        title: 'Remove this KPI?', message: '${kpi['title']}', confirmLabel: 'Remove', destructive: true);
    if (!confirmed || !mounted) return;
    await runWorkspaceAction(context, () => _api.deleteKpi(intOf(kpi['id'])), onDone: _reload);
  }

  Future<void> _submit() async {
    final confirmed = await confirmDialog(context,
        title: 'Submit your KPIs?',
        message: '${_boardApproval ? 'The Board Chair' : 'Your supervisor'} will be asked to approve every draft or returned KPI.',
        confirmLabel: 'Submit');
    if (!confirmed || !mounted) return;
    await runWorkspaceAction(context, _api.submitKpis, onDone: _reload);
  }

  Future<void> _return(Map<String, dynamic> person, List<int> ids) async {
    final comment = TextEditingController();
    await showFormSheet(
      context,
      title: 'Return for changes',
      submitLabel: 'Return KPIs',
      fields: (context, setState, errors) => TextField(
        controller: comment,
        maxLines: 3,
        decoration: InputDecoration(
          labelText: 'What should ${person['name']} change?',
          errorText: errors['review_comment'],
          errorMaxLines: 3,
        ),
      ),
      onSubmit: (errors) => submitSheet(
        context,
        errors,
        () => _api.reviewKpis(intOf(person['employee_id']), ids, approve: false, comment: comment.text),
        onDone: _reload,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('My KPIs')),
      floatingActionButton: _hasRecord
          ? FloatingActionButton.extended(onPressed: _edit, icon: const Icon(Icons.add), label: const Text('Add KPI'))
          : null,
      body: WorkspaceLoader(
        key: _loader,
        load: _load,
        builder: (context, data, reload) {
          final review = listOf(data['to_review']);
          return RefreshableList(children: [
            if (data['can_manage_staff'] == true)
              Card(
                child: ListTile(
                  leading: const Icon(Icons.groups_outlined),
                  title: const Text('Set KPIs for staff'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.of(context)
                      .push(MaterialPageRoute(builder: (_) => const StaffKpisScreen()))
                      .then((_) => reload()),
                ),
              ),
            for (final person in review) ...[
              SectionHeader(title: '${person['name']}: KPIs to approve'),
              _ReviewCard(
                kpis: listOf(person['kpis']),
                onApprove: (ids) => runWorkspaceAction(
                  context,
                  () => _api.reviewKpis(intOf(person['employee_id']), ids, approve: true),
                  onDone: reload,
                ),
                onReturn: (ids) => _return(person, ids),
              ),
            ],
            if (review.isNotEmpty && data['has_staff_record'] == true) const SectionHeader(title: 'My own KPIs'),
            if (data['has_staff_record'] != true)
              const InlineEmpty(
                icon: Icons.badge_outlined,
                message: 'HR has not set up your employee record yet, so you cannot add KPIs of your own.',
              )
            else ...[
              _KpiStats(kpis: listOf(data['kpis']), totalWeight: doubleOf(data['total_weight']) ?? 0),
              const SizedBox(height: AppSpacing.md),
              if (_boardApproval)
                const Card(
                  child: ListTile(
                    leading: Icon(Icons.lock_outline),
                    title: Text('Your KPIs are private'),
                    subtitle: Text('Only you and the Board Chair can see them, and only the Board Chair can approve them.'),
                  ),
                ),
              ..._plan(
                context,
                data,
                emptyMessage: 'No KPIs yet. Add the results you are working towards under your contract.',
                onEdit: _edit,
                onDelete: _delete,
                canDelete: (k) => k['status'] != 'approved',
              ),
              if (data['can_submit'] == true) ...[
                const SizedBox(height: AppSpacing.lg),
                FilledButton.icon(
                  onPressed: _submit,
                  icon: const Icon(Icons.send_outlined),
                  label: const Text('Submit for approval'),
                ),
              ],
            ],
          ]);
        },
      ),
    );
  }
}

/// How many KPIs are approved, waiting and still to submit, and their weight.
class _KpiStats extends StatelessWidget {
  const _KpiStats({required this.kpis, required this.totalWeight});

  final List<Map<String, dynamic>> kpis;
  final double totalWeight;

  @override
  Widget build(BuildContext context) {
    int count(String status) => kpis.where((k) => k['status'] == status).length;
    final submitted = count('submitted');
    final returned = count('returned');
    final toSubmit = count('draft') + returned;
    final balanced = (totalWeight - 100).abs() < 0.01;
    return ResponsiveGrid(children: [
      StatCard(
        icon: Icons.check_circle_outline,
        value: '${count('approved')} of ${kpis.length}',
        label: 'KPIs approved',
        tone: PillTone.success,
      ),
      StatCard(
        icon: Icons.hourglass_empty,
        value: '$submitted',
        label: 'Awaiting approval',
        caption: submitted > 0 ? null : 'Nothing waiting',
        accent: StatAccent.at(1),
        tone: submitted > 0 ? PillTone.warning : null,
      ),
      StatCard(
        icon: Icons.edit_outlined,
        value: '$toSubmit',
        label: 'To submit',
        caption: returned > 0 ? '$returned returned' : null,
        accent: StatAccent.at(2),
        tone: returned > 0 ? PillTone.danger : null,
      ),
      StatCard(
        icon: Icons.balance,
        value: _weight(totalWeight),
        label: 'Total weight',
        caption: balanced ? 'Adds up to 100%' : 'Should be 100%',
        accent: StatAccent.at(3),
        tone: balanced ? PillTone.success : (kpis.isEmpty ? null : PillTone.warning),
      ),
    ]);
  }
}

/// One person's submitted KPIs: tick the ones to decide on (all to start with).
class _ReviewCard extends StatefulWidget {
  const _ReviewCard({required this.kpis, required this.onApprove, required this.onReturn});

  final List<Map<String, dynamic>> kpis;
  final ValueChanged<List<int>> onApprove;
  final ValueChanged<List<int>> onReturn;

  @override
  State<_ReviewCard> createState() => _ReviewCardState();
}

class _ReviewCardState extends State<_ReviewCard> {
  final _unticked = <int>{};

  @override
  Widget build(BuildContext context) {
    final ids = widget.kpis.map((k) => intOf(k['id'])).where((id) => !_unticked.contains(id)).toList();
    return Card(
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        for (final k in widget.kpis)
          CheckboxListTile(
            controlAffinity: ListTileControlAffinity.leading,
            value: ids.contains(intOf(k['id'])),
            onChanged: (v) =>
                setState(() => v == true ? _unticked.remove(intOf(k['id'])) : _unticked.add(intOf(k['id']))),
            title: Text('${k['title']}'),
            subtitle: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [Text('${k['kra']}'), _KpiFacts(k)],
            ),
          ),
        Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Wrap(spacing: AppSpacing.sm, runSpacing: AppSpacing.sm, alignment: WrapAlignment.end, children: [
            OutlinedButton(onPressed: ids.isEmpty ? null : () => widget.onReturn(ids), child: const Text('Return')),
            FilledButton(onPressed: ids.isEmpty ? null : () => widget.onApprove(ids), child: const Text('Approve')),
          ]),
        ),
      ]),
    );
  }
}

/* ================================================================ staff KPIs */

/// Supervisors see their team; HR and administrators see all staff.
class StaffKpisScreen extends StatefulWidget {
  const StaffKpisScreen({super.key});

  @override
  State<StaffKpisScreen> createState() => _StaffKpisScreenState();
}

class _StaffKpisScreenState extends State<StaffKpisScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  final _search = TextEditingController();
  Timer? _debounce;
  int _pages = 1;

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  /// Pages 1 to [_pages] joined, so "Show more" keeps what is on screen.
  Future<Map<String, dynamic>> _load() async {
    final rows = <Map<String, dynamic>>[];
    var last = 1;
    for (var page = 1; page <= _pages && page <= last; page++) {
      final data = await _api.staffKpis(search: _search.text.trim(), page: page);
      rows.addAll(listOf(data['data']));
      last = intOf(data['last_page']);
    }
    return {'data': rows, 'more': last > _pages};
  }

  void _searchChanged(String _) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      _pages = 1;
      _loader.currentState?.reload();
    });
  }

  String _summary(Map<String, dynamic> person) {
    final count = intOf(person['kpis']);
    return [
      if (person['position'] != null) '${person['position']}',
      count == 0
          ? 'No KPIs yet'
          : '$count ${count == 1 ? 'KPI' : 'KPIs'}, ${person['approved']} approved, weight ${_weight(person['total_weight'])}',
      if (intOf(person['submitted']) > 0) '${person['submitted']} waiting for approval',
    ].join('\n');
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Staff KPIs')),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.page, AppSpacing.md, AppSpacing.page, 0),
          child: TextField(
            controller: _search,
            onChanged: _searchChanged,
            textInputAction: TextInputAction.search,
            decoration: const InputDecoration(labelText: 'Search staff', prefixIcon: Icon(Icons.search)),
          ),
        ),
        Expanded(
          child: WorkspaceLoader(
            key: _loader,
            load: _load,
            builder: (context, data, reload) {
              final staff = listOf(data['data']);
              return RefreshableList(children: [
                if (staff.isEmpty) const InlineEmpty(icon: Icons.person_search_outlined, message: 'No staff found.'),
                for (final person in staff)
                  Card(
                    margin: const EdgeInsets.only(bottom: AppSpacing.sm),
                    child: ListTile(
                      title: Text('${person['name']}'),
                      subtitle: Text(_summary(person)),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => Navigator.of(context)
                          .push(MaterialPageRoute(
                            builder: (_) =>
                                StaffKpiPlanScreen(employeeId: intOf(person['id']), name: '${person['name']}'),
                          ))
                          .then((_) => reload()),
                    ),
                  ),
                if (data['more'] == true)
                  TextButton(
                    onPressed: () {
                      _pages++;
                      reload();
                    },
                    child: const Text('Show more'),
                  ),
              ]);
            },
          ),
        ),
      ]),
    );
  }
}

/// One staff member's KPIs, set by their supervisor, HR or an administrator.
class StaffKpiPlanScreen extends StatefulWidget {
  const StaffKpiPlanScreen({super.key, required this.employeeId, required this.name});

  final int employeeId;
  final String name;

  @override
  State<StaffKpiPlanScreen> createState() => _StaffKpiPlanScreenState();
}

class _StaffKpiPlanScreenState extends State<StaffKpiPlanScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();

  Future<void> _reload() async => _loader.currentState?.reload();

  Future<void> _edit([Map<String, dynamic>? kpi]) => _editKpi(
        context,
        kpi: kpi,
        title: kpi == null ? 'Set a KPI for ${widget.name}' : 'Edit KPI',
        note: 'Saving approves this KPI and tells ${widget.name}.',
        save: (fields) =>
            kpi == null ? _api.addStaffKpi(widget.employeeId, fields) : _api.updateStaffKpi(intOf(kpi['id']), fields),
        onDone: _reload,
      );

  Future<void> _delete(Map<String, dynamic> kpi) async {
    final confirmed = await confirmDialog(context,
        title: 'Remove this KPI?',
        message: '${kpi['title']}\n\n${widget.name} will be told.',
        confirmLabel: 'Remove',
        destructive: true);
    if (!confirmed || !mounted) return;
    await runWorkspaceAction(context, () => _api.deleteStaffKpi(intOf(kpi['id'])), onDone: _reload);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.name)),
      floatingActionButton:
          FloatingActionButton.extended(onPressed: _edit, icon: const Icon(Icons.add), label: const Text('Set KPI')),
      body: WorkspaceLoader(
        key: _loader,
        load: () => _api.staffKpiPlan(widget.employeeId),
        builder: (context, data, reload) => RefreshableList(
          children: _plan(
            context,
            data,
            emptyMessage: 'No KPIs yet for ${widget.name}.',
            onEdit: _edit,
            onDelete: _delete,
            canDelete: (_) => true,
          ),
        ),
      ),
    );
  }
}
