import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/theme/app_theme.dart';
import '../services/workspace_api.dart';
import '../widgets/state_views.dart';
import 'workspace_widgets.dart';

/// Staff with approved leave, as on the website. A phone is too narrow for names
/// in the month grid, so each day shows how many are away and a tap lists them.
class LeaveCalendarScreen extends StatefulWidget {
  const LeaveCalendarScreen({super.key});

  @override
  State<LeaveCalendarScreen> createState() => _LeaveCalendarScreenState();
}

class _LeaveCalendarScreenState extends State<LeaveCalendarScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  String? _month;
  int? _department;

  /// The day whose people are listed; null lists the whole month.
  String? _day;

  Future<Map<String, dynamic>> _load() => WorkspaceApi.instance.leaveCalendar(month: _month, departmentId: _department);

  void _show({String? month, int? department}) {
    setState(() {
      _month = month;
      _department = department;
      _day = null;
    });
    _loader.currentState?.reload();
  }

  String _shift(String month, int by) {
    final first = DateTime.parse('$month-01');
    return apiDate(DateTime(first.year, first.month + by)).substring(0, 7);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Leave calendar')),
      body: WorkspaceLoader(
        key: _loader,
        load: _load,
        builder: (context, data, reload) {
          final month = '${data['month']}';
          final days = listOf(data['days']);
          final entries = listOf(data['entries']);
          final departments = listOf(data['departments']);
          final day = days.where((d) => d['date'] == _day).firstOrNull;
          final away = day == null ? null : ((day['away'] as List?) ?? const []).map(intOf).toSet();
          final shown = away == null ? entries : entries.where((e) => away.contains(intOf(e['id']))).toList();
          final holiday = day?['holiday'];

          return RefreshableList(children: [
            Row(children: [
              IconButton(tooltip: 'Month before', onPressed: () => _show(month: _shift(month, -1), department: _department), icon: const Icon(Icons.chevron_left)),
              Expanded(child: Text('${data['title']}', textAlign: TextAlign.center, style: Theme.of(context).textTheme.titleMedium)),
              IconButton(tooltip: 'Month after', onPressed: () => _show(month: _shift(month, 1), department: _department), icon: const Icon(Icons.chevron_right)),
            ]),
            if (departments.isNotEmpty) ...[
              const SizedBox(height: AppSpacing.sm),
              DropdownButtonFormField<int?>(
                initialValue: _department,
                isExpanded: true,
                decoration: const InputDecoration(labelText: 'Department'),
                items: [
                  const DropdownMenuItem<int?>(value: null, child: Text('All departments')),
                  for (final d in departments) DropdownMenuItem<int?>(value: intOf(d['id']), child: Text('${d['name']}', overflow: TextOverflow.ellipsis)),
                ],
                onChanged: (v) => _show(month: month, department: v),
              ),
            ],
            const SizedBox(height: AppSpacing.md),
            _MonthGrid(
              days: days,
              today: '${data['today']}',
              selected: _day,
              onTap: (date) => setState(() => _day = _day == date ? null : date),
            ),
            SectionHeader(
              title: day == null ? 'Away in ${data['title']}' : 'Away on ${formatDateTime(_day, withTime: false)}',
              actionLabel: day == null ? null : 'Whole month',
              onAction: day == null ? null : () => setState(() => _day = null),
            ),
            if (holiday != null) NoticeCard(icon: Icons.flag_outlined, message: 'Public holiday: $holiday'),
            if (shown.isEmpty)
              InlineEmpty(icon: Icons.event_available_outlined, message: day == null ? 'No approved leave this month.' : 'No one is on approved leave this day.'),
            for (final e in shown) _LeaveTile(e),
            const SizedBox(height: AppSpacing.md),
            Text('Weekends and public holidays are not counted as leave days.', style: Theme.of(context).textTheme.bodySmall),
          ]);
        },
      ),
    );
  }
}

class _LeaveTile extends StatelessWidget {
  const _LeaveTile(this.entry);

  final Map<String, dynamic> entry;

  @override
  Widget build(BuildContext context) {
    final from = formatDateTime(entry['start_date'], withTime: false);
    final to = formatDateTime(entry['end_date'], withTime: false);
    final count = doubleOf(entry['days']) ?? 0;
    final department = entry['department'];
    return Card(
      child: ListTile(
        leading: CircleAvatar(child: Text(initialsOf(entry['name']?.toString()))),
        title: Text('${entry['name']}'),
        subtitle: Text([
          '${entry['type']} · ${formatNumber(count)} ${count == 1 ? 'day' : 'days'}',
          from == to ? '$from' : '$from to $to',
          if (department != null) '$department',
        ].join('\n')),
      ),
    );
  }
}

class _MonthGrid extends StatelessWidget {
  const _MonthGrid({required this.days, required this.today, required this.selected, required this.onTap});

  final List<Map<String, dynamic>> days;
  final String today;
  final String? selected;
  final ValueChanged<String> onTap;

  @override
  Widget build(BuildContext context) {
    if (days.isEmpty) return const SizedBox.shrink();
    final blanks = DateTime.parse('${days.first['date']}').weekday - 1;
    final cells = <Widget>[
      for (var i = 0; i < blanks; i++) const SizedBox.shrink(),
      for (final d in days)
        _DayCell(day: d, isToday: d['date'] == today, isSelected: d['date'] == selected, onTap: () => onTap('${d['date']}')),
    ];
    while (cells.length % 7 != 0) {
      cells.add(const SizedBox.shrink());
    }
    return Column(children: [
      Row(children: [
        for (final name in const ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'])
          Expanded(child: ExcludeSemantics(child: Text(name, textAlign: TextAlign.center, maxLines: 1, style: Theme.of(context).textTheme.labelSmall))),
      ]),
      const SizedBox(height: AppSpacing.xs),
      for (var i = 0; i < cells.length; i += 7) Row(children: [for (final c in cells.sublist(i, i + 7)) Expanded(child: c)]),
    ]);
  }
}

class _DayCell extends StatelessWidget {
  const _DayCell({required this.day, required this.isToday, required this.isSelected, required this.onTap});

  final Map<String, dynamic> day;
  final bool isToday;
  final bool isSelected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final date = '${day['date']}';
    final away = ((day['away'] as List?) ?? const []).length;
    final holiday = day['holiday'];
    final foreground = isSelected ? scheme.onPrimary : (away > 0 ? scheme.onPrimaryContainer : scheme.onSurface);

    return Semantics(
      button: true,
      selected: isSelected,
      excludeSemantics: true,
      onTap: onTap,
      label: [
        formatDateTime(date, withTime: false),
        if (isToday) 'today',
        if (holiday != null) '$holiday',
        away == 0 ? 'no one away' : '$away away',
      ].join(', '),
      child: Padding(
        padding: const EdgeInsets.all(2),
        child: Material(
          color: isSelected ? scheme.primary : (away > 0 ? scheme.primaryContainer : Colors.transparent),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(10),
            side: isToday ? BorderSide(color: scheme.primary, width: 2) : BorderSide.none,
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: SizedBox(
              height: 50,
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  Text('${DateTime.parse(date).day}', style: TextStyle(color: foreground, fontWeight: isToday ? FontWeight.bold : null)),
                  if (away > 0)
                    Text('$away away', style: TextStyle(color: foreground, fontSize: 10))
                  else if (holiday != null)
                    Icon(Icons.flag, size: 12, color: isSelected ? scheme.onPrimary : scheme.primary),
                ]),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
