import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/theme/app_theme.dart';
import '../services/workspace_api.dart';
import '../widgets/feedback.dart';
import '../widgets/state_views.dart';
import 'workspace_widgets.dart';

WorkspaceApi get _api => WorkspaceApi.instance;

/// "12.5%" or "—".
String pct(dynamic value) {
  final v = doubleOf(value);
  if (v == null) return '—';
  final text = v.toStringAsFixed(1);
  return '${text.endsWith('.0') ? text.substring(0, text.length - 2) : text}%';
}

/// "1,234" for whole numbers, the value as text otherwise.
String number(dynamic value) {
  if (value == null) return '—';
  if (value is num) {
    if (value == value.roundToDouble()) {
      final digits = value.toInt().toString();
      return digits.replaceAllMapped(RegExp(r'\B(?=(\d{3})+(?!\d))'), (_) => ',');
    }
    return value.toStringAsFixed(2).replaceFirst(RegExp(r'\.?0+$'), '');
  }
  return '$value';
}

enum RateGood { high, low }

/// Green / amber / red for a rate. For attendance or achievement higher is
/// better; for dropouts lower is better.
PillTone rateTone(dynamic value, {RateGood good = RateGood.high, double ok = 75, double warn = 40}) {
  final v = doubleOf(value);
  if (v == null) return PillTone.neutral;
  if (good == RateGood.high) {
    return v >= ok ? PillTone.success : (v >= warn ? PillTone.warning : PillTone.danger);
  }
  return v <= ok ? PillTone.success : (v <= warn ? PillTone.warning : PillTone.danger);
}

/* ================================================================= widgets */

/// One figure with a label and an optional hint.
class Metric {
  const Metric(this.label, this.value, [this.hint, this.tone]);

  final String label;
  final String value;
  final String? hint;
  final PillTone? tone;
}

/// A grid of [Metric] cards, two or three across.
class MetricGrid extends StatelessWidget {
  const MetricGrid({super.key, required this.metrics});

  final List<Metric> metrics;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return LayoutBuilder(builder: (context, constraints) {
      final columns = constraints.maxWidth > 560 ? 3 : 2;
      final width = (constraints.maxWidth - (columns - 1) * AppSpacing.sm) / columns;
      return Wrap(
        spacing: AppSpacing.sm,
        runSpacing: AppSpacing.sm,
        children: [
          for (final m in metrics)
            SizedBox(
              width: width,
              child: Card(
                margin: EdgeInsets.zero,
                child: Semantics(
                  label: '${m.label}: ${m.value}${m.hint == null ? '' : '. ${m.hint}'}',
                  excludeSemantics: true,
                  child: Padding(
                    padding: const EdgeInsets.all(AppSpacing.md),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(m.label, style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                      const SizedBox(height: AppSpacing.xs),
                      Text(m.value,
                          style: theme.textTheme.headlineSmall?.copyWith(
                            color: m.tone == null || m.tone == PillTone.neutral ? null : StatusPill.colors(context, m.tone!).$2,
                            fontWeight: FontWeight.w600,
                          )),
                      if (m.hint != null) Text(m.hint!, style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                    ]),
                  ),
                ),
              ),
            ),
        ],
      );
    });
  }
}

/// A labelled progress bar coloured by [tone].
class RateBar extends StatelessWidget {
  const RateBar({super.key, required this.value, this.label, this.tone});

  final dynamic value;
  final String? label;
  final PillTone? tone;

  @override
  Widget build(BuildContext context) {
    final v = doubleOf(value);
    final fill = switch (tone ?? rateTone(v)) {
      PillTone.success => const Color(0xFF12B76A),
      PillTone.warning => const Color(0xFFF79009),
      PillTone.danger => const Color(0xFFF04438),
      _ => Theme.of(context).colorScheme.outline,
    };
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      ClipRRect(
        borderRadius: BorderRadius.circular(AppRadius.pill),
        child: LinearProgressIndicator(
          value: v == null ? 0 : (v / 100).clamp(0.0, 1.0),
          minHeight: 8,
          backgroundColor: Theme.of(context).colorScheme.surfaceContainerHighest,
          color: v == null ? Theme.of(context).colorScheme.outline : fill,
          semanticsLabel: label,
          semanticsValue: pct(v),
        ),
      ),
      const SizedBox(height: 2),
      Text(label == null ? pct(v) : '$label ${pct(v)}', style: Theme.of(context).textTheme.bodySmall),
    ]);
  }
}

/// "Label  value" row inside a card.
class _Pair extends StatelessWidget {
  const _Pair(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final muted = Theme.of(context).colorScheme.onSurfaceVariant;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(child: Text(label, style: TextStyle(color: muted))),
        const SizedBox(width: AppSpacing.sm),
        Flexible(child: Text(value, textAlign: TextAlign.end, style: const TextStyle(fontWeight: FontWeight.w600))),
      ]),
    );
  }
}

/* ========================================================= MEAL dashboard */

class MealDashboardScreen extends StatelessWidget {
  const MealDashboardScreen({super.key});

  static const _tabs = ['Overall impact', 'Programmes', 'Projects', 'Indicators', 'Frameworks', 'Surveys'];

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: _tabs.length,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('MEAL dashboard'),
          bottom: TabBar(isScrollable: true, tabAlignment: TabAlignment.start, tabs: [for (final t in _tabs) Tab(text: t)]),
        ),
        body: WorkspaceLoader(
          load: _api.mealDashboard,
          builder: (context, data, reload) {
            final o = data['overview'] is Map ? Map<String, dynamic>.from(data['overview']) : <String, dynamic>{};
            final indicators = listOf(data['indicators']);
            return TabBarView(children: [
              _impact(context, o, indicators),
              _programmes(listOf(data['programmes'])),
              _projects(listOf(data['projects'])),
              _indicators(indicators),
              _frameworks(listOf(data['frameworks'])),
              _surveys(listOf(data['surveys'])),
            ]);
          },
        ),
      ),
    );
  }

  Widget _impact(BuildContext context, Map<String, dynamic> o, List<Map<String, dynamic>> indicators) {
    final outcomes = o['outcomes_by_type'] is Map ? Map<String, dynamic>.from(o['outcomes_by_type']) : <String, dynamic>{};
    final headline = indicators.where((i) => i['level'] == 'impact' || i['level'] == 'outcome').toList();
    return RefreshableList(children: [
      MetricGrid(metrics: [
        Metric('Participants reached', number(o['participants'])),
        Metric('Enrolments', number(o['enrolments']), '${number(o['completed'])} completed'),
        Metric('Completion rate', pct(o['completion_rate'])),
        Metric('Dropout rate', pct(o['dropout_rate']), 'Withdrawn or cancelled', rateTone(o['dropout_rate'], good: RateGood.low, ok: 10, warn: 25)),
        Metric('Certificates', number(o['certificates'])),
        Metric('Verified outcomes', number(o['verified_outcomes'])),
        Metric('Active mentorships', number(o['active_mentorships'])),
        Metric('Indicators on track', '${intOf(o['indicators_on_track'])} / ${intOf(o['indicators'])}', '${intOf(o['indicators_behind'])} behind'),
      ]),
      const SectionHeader(title: 'Impact and outcome indicators'),
      if (headline.isEmpty) const InlineEmpty(icon: Icons.insights_outlined, message: 'No impact or outcome indicators yet.'),
      for (final i in headline) _IndicatorCard(indicator: i),
      if (outcomes.isNotEmpty) ...[
        const SectionHeader(title: 'Verified participant outcomes'),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.md),
            child: Column(children: [for (final e in outcomes.entries) _Pair(e.key, number(e.value))]),
          ),
        ),
      ],
    ]);
  }

  Widget _programmes(List<Map<String, dynamic>> programmes) => RefreshableList(children: [
        if (programmes.isEmpty) const InlineEmpty(icon: Icons.account_tree_outlined, message: 'No programmes yet.'),
        for (final p in programmes)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Expanded(child: Text('${p['name']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16))),
                  StatusPill(label: humanise(p['status']), tone: toneFor('${p['status']}')),
                ]),
                const SizedBox(height: AppSpacing.sm),
                RateBar(value: p['progress'], label: 'Progress'),
                const SizedBox(height: AppSpacing.sm),
                _Pair('Projects · cohorts', '${intOf(p['projects'])} · ${intOf(p['cohorts'])}'),
                _Pair('Enrolled', number(p['enrolled'])),
                _Pair('Completed', number(p['completed'])),
                _Pair('Dropped out', '${number(p['dropped'])}${intOf(p['enrolled']) > 0 ? ' (${pct(intOf(p['dropped']) / intOf(p['enrolled']) * 100)})' : ''}'),
                _Pair('Targets met', '${intOf(p['targets_achieved'])} / ${intOf(p['targets'])}'),
              ]),
            ),
          ),
      ]);

  Widget _projects(List<Map<String, dynamic>> projects) => RefreshableList(children: [
        if (projects.isEmpty) const InlineEmpty(icon: Icons.folder_outlined, message: 'No projects yet.'),
        for (final p in projects)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Expanded(child: Text('${p['name']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16))),
                  StatusPill(label: humanise(p['status']), tone: toneFor('${p['status']}')),
                ]),
                if (p['programme'] != null) Text('${p['programme']}', style: const TextStyle(fontSize: 13)),
                const SizedBox(height: AppSpacing.sm),
                RateBar(value: p['progress'], label: 'Progress'),
                const SizedBox(height: AppSpacing.sm),
                _Pair('Activities done', '${intOf(p['activities_done'])} / ${intOf(p['activities'])}'),
                _Pair('Enrolled · completed', '${number(p['enrolled'])} · ${number(p['completed'])}'),
                _Pair('Indicators on track', '${intOf(p['indicators_on_track'])} / ${intOf(p['indicators'])}'),
              ]),
            ),
          ),
      ]);

  Widget _indicators(List<Map<String, dynamic>> indicators) {
    const order = ['impact', 'outcome', 'output', 'activity'];
    final sorted = [...indicators]..sort((a, b) {
        final ai = order.indexOf('${a['level']}');
        final bi = order.indexOf('${b['level']}');
        return (ai < 0 ? 9 : ai).compareTo(bi < 0 ? 9 : bi);
      });
    return RefreshableList(children: [
      if (sorted.isEmpty) const InlineEmpty(icon: Icons.insights_outlined, message: 'No indicators yet.'),
      for (final i in sorted) _IndicatorCard(indicator: i),
    ]);
  }

  Widget _frameworks(List<Map<String, dynamic>> frameworks) => RefreshableList(children: [
        if (frameworks.isEmpty) const InlineEmpty(icon: Icons.account_tree_outlined, message: 'No results frameworks yet.'),
        for (final f in frameworks)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${f['title']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16)),
                if (f['programme'] != null || f['project'] != null)
                  Text([f['programme'], f['project']].where((v) => v != null).join(' / '), style: const TextStyle(fontSize: 13)),
                const SizedBox(height: AppSpacing.sm),
                Wrap(spacing: AppSpacing.xs, runSpacing: AppSpacing.xs, children: [
                  for (final level in const ['impact', 'outcome', 'output', 'activity'])
                    InfoChip(label: '${humanise(level)}: ${intOf((f['levels'] as Map?)?[level])}'),
                ]),
                const SizedBox(height: AppSpacing.sm),
                RateBar(value: f['average'], label: 'Average achievement'),
                _Pair('Indicators on track', '${intOf(f['on_track'])} / ${intOf(f['indicators'])}'),
              ]),
            ),
          ),
      ]);

  Widget _surveys(List<Map<String, dynamic>> surveys) => RefreshableList(children: [
        if (surveys.isEmpty) const InlineEmpty(icon: Icons.poll_outlined, message: 'No surveys yet.'),
        for (final s in surveys)
          Card(
            child: ListTile(
              title: Text('${s['title']}'),
              subtitle: Text('${number(s['submitted'])} responses · ${number(s['drafts'])} drafts'
                  '${s['average_score'] == null ? '' : ' · average ${pct(s['average_score'])}'}'),
              trailing: StatusPill(label: humanise(s['status']), tone: toneFor('${s['status']}')),
            ),
          ),
      ]);
}

class _IndicatorCard extends StatelessWidget {
  const _IndicatorCard({required this.indicator});

  final Map<String, dynamic> indicator;

  @override
  Widget build(BuildContext context) {
    final i = indicator;
    final percent = doubleOf(i['percent']);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Text('${i['name']}', style: const TextStyle(fontWeight: FontWeight.w600))),
            const SizedBox(width: AppSpacing.sm),
            InfoChip(label: humanise(i['level'])),
          ]),
          if (i['code'] != null || i['unit'] != null)
            Text([i['code'], i['unit']].where((v) => v != null && '$v'.isNotEmpty).join(' · '), style: const TextStyle(fontSize: 12)),
          const SizedBox(height: AppSpacing.sm),
          Row(children: [
            for (final (label, value) in [('Baseline', i['baseline']), ('Target', i['target']), ('Actual', i['actual'])])
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(label, style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.onSurfaceVariant)),
                  Text(number(value), style: const TextStyle(fontWeight: FontWeight.w600)),
                ]),
              ),
          ]),
          const SizedBox(height: AppSpacing.xs),
          percent == null
              ? Text('No verified result yet', style: TextStyle(fontSize: 12, color: Theme.of(context).colorScheme.onSurfaceVariant))
              : RateBar(value: percent, label: 'Achieved'),
        ]),
      ),
    );
  }
}

/* ===================================================== Learning dashboard */

class LearningDashboardScreen extends StatefulWidget {
  const LearningDashboardScreen({super.key});

  @override
  State<LearningDashboardScreen> createState() => _LearningDashboardScreenState();
}

class _LearningDashboardScreenState extends State<LearningDashboardScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  int? _courseId;
  int? _cohortId;

  void _filter({int? course, int? cohort}) {
    setState(() {
      _courseId = course;
      _cohortId = cohort;
    });
    _loader.currentState?.reload();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Learning dashboard')),
      body: WorkspaceLoader(
        key: _loader,
        load: () => _api.learningDashboard(courseId: _courseId, cohortId: _cohortId),
        builder: (context, data, reload) {
          final s = data['summary'] is Map ? Map<String, dynamic>.from(data['summary']) : <String, dynamic>{};
          final options = data['options'] is Map ? Map<String, dynamic>.from(data['options']) : <String, dynamic>{};
          final courses = listOf(options['courses']);
          final cohorts = listOf(options['cohorts']);
          final atRisk = listOf(data['at_risk']);
          final enrolled = intOf(s['enrolled']);

          return RefreshableList(children: [
            Row(children: [
              Expanded(
                child: DropdownButtonFormField<int?>(
                  initialValue: _courseId,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Course'),
                  items: [
                    const DropdownMenuItem<int?>(value: null, child: Text('All courses')),
                    for (final c in courses) DropdownMenuItem<int?>(value: intOf(c['id']), child: Text('${c['name']}', overflow: TextOverflow.ellipsis)),
                  ],
                  onChanged: (v) => _filter(course: v, cohort: _cohortId),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: DropdownButtonFormField<int?>(
                  initialValue: _cohortId,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Cohort'),
                  items: [
                    const DropdownMenuItem<int?>(value: null, child: Text('All cohorts')),
                    for (final c in cohorts) DropdownMenuItem<int?>(value: intOf(c['id']), child: Text('${c['name']}', overflow: TextOverflow.ellipsis)),
                  ],
                  onChanged: (v) => _filter(course: _courseId, cohort: v),
                ),
              ),
            ]),
            const SizedBox(height: AppSpacing.md),
            if (s.isEmpty)
              const InlineEmpty(icon: Icons.school_outlined, message: 'No enrolment data yet.')
            else ...[
              MetricGrid(metrics: [
                Metric('Enrolled', number(enrolled), '${number(s['active'])} still learning'),
                Metric('Attendance rate', pct(s['attendance_rate']), '${number(s['attended'])} of ${number(s['expected'])} expected', rateTone(s['attendance_rate'], ok: 75, warn: 50)),
                Metric('Dropout rate', pct(s['dropout_rate']), '${number(s['dropped'])} of ${number(enrolled)} enrolled', rateTone(s['dropout_rate'], good: RateGood.low, ok: 10, warn: 25)),
                Metric('Completion rate', pct(s['completion_rate']), '${number(s['completed'])} completed'),
                Metric('Sessions held', number(s['sessions']), '${number(s['absent'])} absences'),
                Metric('Low attendance', number(atRisk.length), 'Learners under 50%', atRisk.isEmpty ? PillTone.success : PillTone.danger),
              ]),
              const SizedBox(height: AppSpacing.sm),
              Text(
                'Attendance = present or late marks ÷ (sessions held × learners still enrolled). Dropouts are withdrawn or cancelled enrolments.',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
              ),
              const SectionHeader(title: 'Last six months'),
              Card(
                child: Column(children: [
                  for (final m in listOf(data['months']))
                    ListTile(
                      dense: true,
                      title: Text('${m['label']}'),
                      subtitle: Text('${intOf(m['enrolled'])} enrolled · ${intOf(m['dropped'])} dropped out · ${intOf(m['sessions'])} sessions'),
                      trailing: Text(pct(m['attendance_rate']), style: Theme.of(context).textTheme.titleMedium),
                    ),
                ]),
              ),
              const SectionHeader(title: 'By course'),
              for (final c in listOf(data['courses'])) _GroupCard(row: c),
              if (listOf(data['cohorts']).isNotEmpty) ...[
                const SectionHeader(title: 'By cohort'),
                for (final c in listOf(data['cohorts'])) _GroupCard(row: c),
              ],
              const SectionHeader(title: 'Low attendance'),
              if (atRisk.isEmpty) const InlineEmpty(icon: Icons.check_circle_outline, message: 'No learners below 50% attendance.'),
              for (final r in atRisk)
                Card(
                  child: ListTile(
                    title: Text('${r['name'] ?? 'Learner'}'),
                    subtitle: Text('${r['course']} · attended ${intOf(r['attended'])} of ${intOf(r['sessions'])}'),
                    trailing: StatusPill(label: pct(r['rate']), tone: PillTone.danger),
                  ),
                ),
            ],
          ]);
        },
      ),
    );
  }
}

class _GroupCard extends StatelessWidget {
  const _GroupCard({required this.row});

  final Map<String, dynamic> row;

  @override
  Widget build(BuildContext context) {
    final r = row;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${r['name']}', style: const TextStyle(fontWeight: FontWeight.w600)),
          const SizedBox(height: AppSpacing.xs),
          Text('${number(r['enrolled'])} enrolled · ${number(r['active'])} learning · ${number(r['completed'])} completed · ${number(r['dropped'])} dropped out',
              style: const TextStyle(fontSize: 13)),
          const SizedBox(height: AppSpacing.sm),
          Row(children: [
            Expanded(
              child: r['attendance_rate'] == null
                  ? const Text('Attendance: no sessions', style: TextStyle(fontSize: 12))
                  : RateBar(value: r['attendance_rate'], label: 'Attendance', tone: rateTone(r['attendance_rate'], ok: 75, warn: 50)),
            ),
            const SizedBox(width: AppSpacing.md),
            Expanded(child: RateBar(value: r['dropout_rate'], label: 'Dropouts', tone: rateTone(r['dropout_rate'], good: RateGood.low, ok: 10, warn: 25))),
          ]),
        ]),
      ),
    );
  }
}

/* ================================================================ Reports */

class MealReportsScreen extends StatefulWidget {
  const MealReportsScreen({super.key});

  @override
  State<MealReportsScreen> createState() => _MealReportsScreenState();
}

class _MealReportsScreenState extends State<MealReportsScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  Map<String, dynamic> _last = const {};

  Future<void> _generate() async {
    final types = listOf(_last['types']);
    final calls = listOf(_last['course_calls']);
    if (types.isEmpty) return;

    var type = '${types.first['key']}';
    final now = DateTime.now();
    final months = [for (var i = 0; i < 24; i++) DateTime(now.year, now.month - i, 1)];
    final quarters = [for (var i = 0; i < 8; i++) DateTime(now.year, ((now.month - 1) ~/ 3) * 3 + 1 - i * 3, 1)];
    final years = [for (var i = 0; i < 6; i++) DateTime(now.year - i, 1, 1)];
    DateTime month = months[1], quarter = quarters[1], year = years[1];
    DateTime from = DateTime(now.year, 1, 1), to = now;
    int? callId;

    String? unitOf(String key) => types.firstWhere((t) => t['key'] == key, orElse: () => const {})['periodic']?.toString();
    const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    await showFormSheet(
      context,
      title: 'Generate a report',
      submitLabel: 'Generate',
      fields: (context, setState, errors) {
        final unit = unitOf(type);
        return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          DropdownButtonFormField<String>(
            initialValue: type,
            isExpanded: true,
            decoration: InputDecoration(labelText: 'Report', errorText: errors['type']),
            items: [for (final t in types) DropdownMenuItem(value: '${t['key']}', child: Text('${t['label']}', overflow: TextOverflow.ellipsis))],
            onChanged: (v) => setState(() => type = v ?? type),
          ),
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.xs),
            child: Text('${types.firstWhere((t) => t['key'] == type)['description']}', style: Theme.of(context).textTheme.bodySmall),
          ),
          const SizedBox(height: AppSpacing.md),
          if (unit == 'month')
            DropdownButtonFormField<DateTime>(
              initialValue: month,
              decoration: const InputDecoration(labelText: 'Month'),
              items: [for (final m in months) DropdownMenuItem(value: m, child: Text('${monthNames[m.month - 1]} ${m.year}'))],
              onChanged: (v) => setState(() => month = v ?? month),
            )
          else if (unit == 'quarter')
            DropdownButtonFormField<DateTime>(
              initialValue: quarter,
              decoration: const InputDecoration(labelText: 'Quarter'),
              items: [for (final q in quarters) DropdownMenuItem(value: q, child: Text('Q${(q.month - 1) ~/ 3 + 1} ${q.year}'))],
              onChanged: (v) => setState(() => quarter = v ?? quarter),
            )
          else if (unit == 'year')
            DropdownButtonFormField<DateTime>(
              initialValue: year,
              decoration: const InputDecoration(labelText: 'Year'),
              items: [for (final y in years) DropdownMenuItem(value: y, child: Text('${y.year}'))],
              onChanged: (v) => setState(() => year = v ?? year),
            )
          else ...[
            DateField(label: 'From', value: from, firstDate: DateTime(now.year - 6), onChanged: (d) => setState(() => from = d)),
            const SizedBox(height: AppSpacing.md),
            DateField(label: 'To', value: to, firstDate: DateTime(now.year - 6), errorText: errors['to'], onChanged: (d) => setState(() => to = d)),
          ],
          if (type == 'course_call' && calls.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.md),
            DropdownButtonFormField<int?>(
              initialValue: callId,
              isExpanded: true,
              decoration: const InputDecoration(labelText: 'Course call'),
              items: [
                const DropdownMenuItem<int?>(value: null, child: Text('All calls open in the period')),
                for (final c in calls) DropdownMenuItem<int?>(value: intOf(c['id']), child: Text('${c['title']}', overflow: TextOverflow.ellipsis)),
              ],
              onChanged: (v) => setState(() => callId = v),
            ),
          ],
        ]);
      },
      onSubmit: (errors) async {
        Map<String, dynamic>? created;
        final unit = unitOf(type);
        final ok = await submitSheet(context, errors, () async {
          created = await _api.generateReport({
            'type': type,
            if (unit == 'month') 'period_date': apiDate(month),
            if (unit == 'quarter') 'period_date': apiDate(quarter),
            if (unit == 'year') 'period_date': apiDate(year),
            if (unit == null) ...{'from': apiDate(from), 'to': apiDate(to)},
            if (type == 'course_call' && callId != null) 'course_call_id': callId,
          });
          return created!;
        }, onDone: () async => _loader.currentState?.reload());
        final id = created == null ? 0 : intOf((created!['report'] as Map?)?['id']);
        if (ok && id > 0 && mounted) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted) _openReport(id);
          });
        }
        return ok;
      },
    );
  }

  void _openReport(int id) {
    Navigator.of(context)
        .push(MaterialPageRoute(builder: (_) => MealReportScreen(reportId: id)))
        .then((_) => _loader.currentState?.reload());
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('MEAL reports')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _generate,
        icon: const Icon(Icons.auto_awesome),
        label: const Text('Generate'),
      ),
      body: WorkspaceLoader(
        key: _loader,
        load: () async => _last = await _api.mealReports(),
        builder: (context, data, reload) {
          final reports = listOf(data['data']);
          return RefreshableList(children: [
            Text('Monthly, quarterly and annual reports are created automatically when each period ends. Generate any other report here.',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
            const SizedBox(height: AppSpacing.md),
            if (reports.isEmpty) const InlineEmpty(icon: Icons.description_outlined, message: 'No reports yet. Tap Generate to create one.'),
            for (final r in reports)
              Card(
                child: ListTile(
                  leading: const Icon(Icons.description_outlined),
                  title: Text('${r['title']}'),
                  subtitle: Text('${r['type_label']} · ${r['auto_generated'] == true ? 'automatic' : 'generated'} ${formatDateTime(r['generated_at'], withTime: false) ?? ''}'),
                  trailing: StatusPill(label: humanise(r['status']), tone: r['status'] == 'approved' ? PillTone.success : PillTone.warning),
                  onTap: () => _openReport(intOf(r['id'])),
                ),
              ),
          ]);
        },
      ),
    );
  }
}

class MealReportScreen extends StatelessWidget {
  const MealReportScreen({super.key, required this.reportId});

  final int reportId;

  @override
  Widget build(BuildContext context) {
    final loader = GlobalKey<WorkspaceLoaderState>();
    return Scaffold(
      appBar: AppBar(title: const Text('Report')),
      body: WorkspaceLoader(
        key: loader,
        load: () => _api.mealReport(reportId),
        builder: (context, r, reload) {
          final narrative = listOf(r['narrative']).where((n) => '${n['text'] ?? ''}'.trim().isNotEmpty).toList();
          final muted = Theme.of(context).colorScheme.onSurfaceVariant;
          return RefreshableList(children: [
            Text('${r['title']}', style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: AppSpacing.xs),
            Row(children: [
              StatusPill(label: humanise(r['status']), tone: r['status'] == 'approved' ? PillTone.success : PillTone.warning),
              const SizedBox(width: AppSpacing.sm),
              Expanded(child: Text('${formatDateTime(r['period_start'], withTime: false)} – ${formatDateTime(r['period_end'], withTime: false)}', style: TextStyle(color: muted))),
            ]),
            const SizedBox(height: AppSpacing.md),
            Wrap(spacing: AppSpacing.sm, runSpacing: AppSpacing.sm, children: [
              FilledButton.tonalIcon(
                onPressed: () => openWebsite(context, r['pdf_path']?.toString()),
                icon: const Icon(Icons.picture_as_pdf_outlined),
                label: const Text('Download PDF'),
              ),
              OutlinedButton.icon(
                onPressed: () => openWebsite(context, r['web_path']?.toString()),
                icon: const Icon(Icons.edit_note),
                label: Text(r['status'] == 'approved' ? 'Open on website' : 'Write narrative on website'),
              ),
              if (r['can_approve'] == true)
                FilledButton.icon(
                  onPressed: () async {
                    final yes = await confirmDialog(context,
                        title: 'Approve this report?', message: 'An approved report is locked. A MEAL manager can reopen it on the website.', confirmLabel: 'Approve');
                    if (!yes || !context.mounted) return;
                    await runWorkspaceAction(context, () => _api.approveReport(reportId), onDone: reload);
                  },
                  icon: const Icon(Icons.check),
                  label: const Text('Approve'),
                ),
            ]),
            for (final n in narrative) ...[
              SectionHeader(title: '${n['label']}'),
              Text('${n['text']}'),
            ],
            for (final section in listOf(r['sections'])) ..._section(context, section),
          ]);
        },
      ),
    );
  }

  List<Widget> _section(BuildContext context, Map<String, dynamic> s) {
    final muted = Theme.of(context).colorScheme.onSurfaceVariant;
    final widgets = <Widget>[
      SectionHeader(title: '${s['title']}'),
      if (s['note'] != null) Padding(padding: const EdgeInsets.only(bottom: AppSpacing.sm), child: Text('${s['note']}', style: TextStyle(color: muted, fontSize: 13))),
    ];

    switch (s['kind']) {
      case 'cards':
        final cards = (s['cards'] as List? ?? const []).whereType<List>().toList();
        widgets.add(cards.isEmpty
            ? Text('No data for this period.', style: TextStyle(color: muted))
            : MetricGrid(metrics: [for (final c in cards) Metric('${c[0]}', number(c[1]), c.length > 2 && c[2] != null ? '${c[2]}' : null)]));
      case 'table':
        final columns = (s['columns'] as List? ?? const []).map((e) => '$e').toList();
        final rows = (s['rows'] as List? ?? const []).whereType<List>().toList();
        if (rows.isEmpty) {
          widgets.add(Text('No data for this period.', style: TextStyle(color: muted)));
        }
        for (final row in rows) {
          widgets.add(Card(
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(number(row.isEmpty ? '' : row.first), style: const TextStyle(fontWeight: FontWeight.w600)),
                for (var i = 1; i < row.length && i < columns.length; i++) _Pair(columns[i], number(row[i])),
              ]),
            ),
          ));
        }
      case 'stories':
        final stories = listOf(s['stories']);
        if (stories.isEmpty) widgets.add(Text('No approved stories with consent in this period.', style: TextStyle(color: muted)));
        for (final story in stories) {
          widgets.add(_StoryCard(story: story));
        }
    }
    return widgets;
  }
}

class _StoryCard extends StatelessWidget {
  const _StoryCard({required this.story});

  final Map<String, dynamic> story;

  @override
  Widget build(BuildContext context) {
    final s = story;
    final muted = Theme.of(context).colorScheme.onSurfaceVariant;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${s['title']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16)),
          Text([s['name'], s['programme'], s['date']].where((v) => v != null).join(' · '), style: TextStyle(color: muted, fontSize: 13)),
          if (s['summary'] != null) Padding(padding: const EdgeInsets.only(top: AppSpacing.sm), child: Text('${s['summary']}', style: const TextStyle(fontWeight: FontWeight.w600))),
          if (s['before'] != null) Padding(padding: const EdgeInsets.only(top: AppSpacing.xs), child: Text('Before: ${s['before']}')),
          Padding(padding: const EdgeInsets.only(top: AppSpacing.xs), child: Text('Change: ${s['change']}')),
          if (s['quote'] != null)
            Padding(padding: const EdgeInsets.only(top: AppSpacing.sm), child: Text('“${s['quote']}”', style: const TextStyle(fontStyle: FontStyle.italic))),
        ]),
      ),
    );
  }
}

/* ======================================================== Success stories */

class SuccessStoriesScreen extends StatefulWidget {
  const SuccessStoriesScreen({super.key});

  @override
  State<SuccessStoriesScreen> createState() => _SuccessStoriesScreenState();
}

class _SuccessStoriesScreenState extends State<SuccessStoriesScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  Map<String, dynamic> _last = const {};

  static const _statusLabels = {'submitted': 'Waiting for review', 'approved': 'Approved', 'rejected': 'Returned'};

  Future<void> _newStory() async {
    final programmes = listOf(_last['programmes']);
    final scopes = listOf(_last['consent_scopes']);
    final title = TextEditingController();
    final name = TextEditingController();
    final summary = TextEditingController();
    final before = TextEditingController();
    final change = TextEditingController();
    final quote = TextEditingController();
    final location = TextEditingController();
    int? programmeId;
    var consent = false;
    var anonymise = false;
    var scope = scopes.isEmpty ? 'internal' : '${scopes.first['key']}';
    DateTime storyDate = DateTime.now();

    await showFormSheet(
      context,
      title: 'New success story',
      submitLabel: 'Submit for review',
      fields: (context, setState, errors) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        TextField(controller: title, textCapitalization: TextCapitalization.sentences, decoration: InputDecoration(labelText: 'Story title', errorText: errors['title'])),
        const SizedBox(height: AppSpacing.md),
        TextField(controller: name, textCapitalization: TextCapitalization.words, decoration: const InputDecoration(labelText: 'Participant name (optional)')),
        const SizedBox(height: AppSpacing.md),
        if (programmes.isNotEmpty) ...[
          DropdownButtonFormField<int?>(
            initialValue: programmeId,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'Programme (optional)'),
            items: [
              const DropdownMenuItem<int?>(value: null, child: Text('—')),
              for (final p in programmes) DropdownMenuItem<int?>(value: intOf(p['id']), child: Text('${p['name']}', overflow: TextOverflow.ellipsis)),
            ],
            onChanged: (v) => setState(() => programmeId = v),
          ),
          const SizedBox(height: AppSpacing.md),
        ],
        DateField(label: 'Date of the story', value: storyDate, firstDate: DateTime(DateTime.now().year - 5), errorText: errors['story_date'], onChanged: (d) => setState(() => storyDate = d)),
        const SizedBox(height: AppSpacing.md),
        TextField(controller: location, decoration: const InputDecoration(labelText: 'Location (optional)')),
        const SizedBox(height: AppSpacing.md),
        TextField(controller: summary, textCapitalization: TextCapitalization.sentences, decoration: const InputDecoration(labelText: 'One-line summary (optional)')),
        const SizedBox(height: AppSpacing.md),
        TextField(controller: before, maxLines: 3, textCapitalization: TextCapitalization.sentences, decoration: const InputDecoration(labelText: 'Situation before (optional)')),
        const SizedBox(height: AppSpacing.md),
        TextField(controller: change, maxLines: 4, textCapitalization: TextCapitalization.sentences, decoration: InputDecoration(labelText: 'Change achieved', errorText: errors['change_achieved'])),
        const SizedBox(height: AppSpacing.md),
        TextField(controller: quote, maxLines: 2, textCapitalization: TextCapitalization.sentences, decoration: const InputDecoration(labelText: 'Quote from the participant (optional)')),
        const SizedBox(height: AppSpacing.sm),
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          value: consent,
          onChanged: (v) => setState(() => consent = v),
          title: const Text('The participant agreed that their story may be used'),
          subtitle: const Text('Only approved stories with consent appear in reports.'),
        ),
        if (consent) ...[
          DropdownButtonFormField<String>(
            initialValue: scope,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'May be used in'),
            items: [for (final s in scopes) DropdownMenuItem(value: '${s['key']}', child: Text('${s['label']}'))],
            onChanged: (v) => setState(() => scope = v ?? scope),
          ),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            value: anonymise,
            onChanged: (v) => setState(() => anonymise = v),
            title: const Text("Withhold the participant's name in reports"),
          ),
        ],
      ]),
      onSubmit: (errors) => submitSheet(
        context,
        errors,
        () => _api.submitStory({
          'title': title.text.trim(),
          'change_achieved': change.text.trim(),
          'story_date': apiDate(storyDate),
          if (name.text.trim().isNotEmpty) 'participant_name': name.text.trim(),
          if (programmeId != null) 'programme_id': programmeId,
          if (location.text.trim().isNotEmpty) 'location': location.text.trim(),
          if (summary.text.trim().isNotEmpty) 'summary': summary.text.trim(),
          if (before.text.trim().isNotEmpty) 'before_situation': before.text.trim(),
          if (quote.text.trim().isNotEmpty) 'quote': quote.text.trim(),
          'consent_obtained': consent,
          if (consent) ...{'consent_date': apiDate(DateTime.now()), 'consent_scope': scope, 'anonymise': anonymise},
        }),
        onDone: () async => _loader.currentState?.reload(),
      ),
    );
  }

  Future<void> _return(Map<String, dynamic> story) async {
    final note = TextEditingController();
    await showFormSheet(
      context,
      title: 'Return the story',
      submitLabel: 'Return',
      fields: (context, setState, errors) => TextField(
        controller: note,
        maxLines: 3,
        decoration: InputDecoration(labelText: 'What needs changing?', errorText: errors['review_note']),
      ),
      onSubmit: (errors) => submitSheet(context, errors, () => _api.reviewStory(intOf(story['id']), 'rejected', note: note.text),
          onDone: () async => _loader.currentState?.reload()),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Success stories')),
      floatingActionButton: FloatingActionButton.extended(onPressed: _newStory, icon: const Icon(Icons.add), label: const Text('New story')),
      body: WorkspaceLoader(
        key: _loader,
        load: () async => _last = await _api.successStories(),
        builder: (context, data, reload) {
          final stories = listOf(data['data']);
          final canReview = data['can_review'] == true;
          final muted = Theme.of(context).colorScheme.onSurfaceVariant;
          return RefreshableList(children: [
            if (stories.isEmpty) const InlineEmpty(icon: Icons.auto_awesome_outlined, message: 'No stories yet. Record a participant\'s story of change with New story.'),
            for (final s in stories)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.md),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Expanded(child: Text('${s['title']}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 16))),
                      StatusPill(label: _statusLabels['${s['status']}'] ?? humanise(s['status']), tone: toneFor('${s['status']}')),
                    ]),
                    Text([s['participant'], s['programme'], formatDateTime(s['story_date'], withTime: false)].where((v) => v != null).join(' · '),
                        style: TextStyle(color: muted, fontSize: 13)),
                    const SizedBox(height: AppSpacing.sm),
                    Text('${s['summary'] ?? s['change_achieved']}', maxLines: 4, overflow: TextOverflow.ellipsis),
                    if (s['consent_obtained'] != true)
                      Padding(padding: const EdgeInsets.only(top: AppSpacing.xs), child: Text('Consent not recorded', style: TextStyle(color: Theme.of(context).colorScheme.error, fontSize: 12))),
                    if (s['review_note'] != null) Padding(padding: const EdgeInsets.only(top: AppSpacing.xs), child: Text('Note: ${s['review_note']}', style: TextStyle(color: muted, fontSize: 12))),
                    if (canReview && s['status'] == 'submitted')
                      Padding(
                        padding: const EdgeInsets.only(top: AppSpacing.sm),
                        child: Wrap(spacing: AppSpacing.sm, children: [
                          FilledButton.tonal(
                            onPressed: s['consent_obtained'] == true
                                ? () => runWorkspaceAction(context, () => _api.reviewStory(intOf(s['id']), 'approved'), onDone: reload)
                                : null,
                            child: const Text('Approve'),
                          ),
                          OutlinedButton(onPressed: () => _return(s), child: const Text('Return')),
                        ]),
                      ),
                  ]),
                ),
              ),
          ]);
        },
      ),
    );
  }
}

