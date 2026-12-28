import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../services/workspace_api.dart';
import '../widgets/state_views.dart';
import 'workspace_widgets.dart';

/// Who reports to whom, from the supervisor on each employee record. Teams
/// open and close; searching lists the matches with who they report to.
class OrgChartScreen extends StatefulWidget {
  const OrgChartScreen({super.key});

  @override
  State<OrgChartScreen> createState() => _OrgChartScreenState();
}

class _OrgChartScreenState extends State<OrgChartScreen> {
  final _search = TextEditingController();

  /// People whose team is open; null until the first load opens the top level.
  Set<int>? _open;

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<Map<String, dynamic>> _load() async {
    final data = await WorkspaceApi.instance.orgChart();
    _open ??= {for (final person in listOf(data['tree'])) intOf(person['id'])};
    return data;
  }

  Iterable<int> _leaders(List<Map<String, dynamic>> people) sync* {
    for (final person in people) {
      final team = listOf(person['children']);
      if (team.isEmpty) continue;
      yield intOf(person['id']);
      yield* _leaders(team);
    }
  }

  /// The open part of the chart, one row per person.
  Iterable<Widget> _rows(List<Map<String, dynamic>> people, Set<int> open, [int depth = 0]) sync* {
    for (final person in people) {
      final id = intOf(person['id']);
      final team = listOf(person['children']);
      final isOpen = open.contains(id);
      yield _PersonCard(
        key: ValueKey(id),
        person: person,
        depth: depth,
        open: team.isEmpty ? null : isOpen,
        onTap: team.isEmpty ? null : () => setState(() => isOpen ? open.remove(id) : open.add(id)),
      );
      if (isOpen) yield* _rows(team, open, depth + 1);
    }
  }

  /// Everyone matching [query], with the name of their supervisor.
  Iterable<Widget> _matches(List<Map<String, dynamic>> people, String query, [String? supervisor]) sync* {
    for (final person in people) {
      final text = [person['name'], person['title'], person['department']].whereType<String>().join(' ').toLowerCase();
      if (text.contains(query)) yield _PersonCard(person: person, supervisor: supervisor);
      yield* _matches(listOf(person['children']), query, '${person['name']}');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('WITU Org Chart')),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.page, AppSpacing.md, AppSpacing.page, 0),
          child: TextField(
            controller: _search,
            onChanged: (_) => setState(() {}),
            textInputAction: TextInputAction.search,
            decoration: const InputDecoration(
              labelText: 'Find a name, job title or department',
              prefixIcon: Icon(Icons.search),
            ),
          ),
        ),
        Expanded(
          child: WorkspaceLoader(
            load: _load,
            builder: (context, data, reload) {
              final tree = listOf(data['tree']);
              final unplaced = listOf(data['unplaced']);
              final query = _search.text.trim().toLowerCase();
              if (query.isNotEmpty) {
                final found = _matches([...tree, ...unplaced], query).toList();
                return RefreshableList(
                  children: found.isEmpty
                      ? const [InlineEmpty(icon: Icons.person_search_outlined, message: 'No one found.')]
                      : found,
                );
              }
              final open = _open ??= {};
              return RefreshableList(children: [
                if (tree.isEmpty)
                  const InlineEmpty(
                    icon: Icons.account_tree_outlined,
                    message: 'The chart appears once supervisors are set on employee records.',
                  )
                else
                  Wrap(alignment: WrapAlignment.end, children: [
                    TextButton(
                      onPressed: () => setState(() => _open = _leaders(tree).toSet()),
                      child: const Text('Expand all'),
                    ),
                    TextButton(onPressed: () => setState(() => _open = {}), child: const Text('Collapse all')),
                  ]),
                ..._rows(tree, open),
                if (unplaced.isNotEmpty) ...[
                  const SectionHeader(title: 'Not on the chart yet'),
                  const Padding(
                    padding: EdgeInsets.only(bottom: AppSpacing.sm),
                    child: Text('HR has not set a supervisor for these people.'),
                  ),
                  for (final person in unplaced) _PersonCard(person: person),
                ],
              ]);
            },
          ),
        ),
      ]),
    );
  }
}

class _PersonCard extends StatelessWidget {
  const _PersonCard({super.key, required this.person, this.depth = 0, this.open, this.onTap, this.supervisor});

  final Map<String, dynamic> person;
  final int depth;

  /// Whether the team is showing, or null for someone without one.
  final bool? open;
  final VoidCallback? onTap;
  final String? supervisor;

  @override
  Widget build(BuildContext context) {
    final reports = intOf(person['reports']);
    final facts = [
      '${person['title'] ?? 'Job title not set'}',
      if (person['department'] != null) '${person['department']}',
      if (supervisor != null) 'Reports to $supervisor',
      if (reports > 0) '$reports in their team',
    ];
    return Padding(
      // Deep levels stop indenting so names stay readable on a small phone.
      padding: EdgeInsets.only(left: depth.clamp(0, 5) * 16.0, bottom: AppSpacing.sm),
      child: Semantics(
        expanded: open,
        child: Card(
          margin: EdgeInsets.zero,
          clipBehavior: Clip.antiAlias,
          child: ListTile(
            title: Text('${person['name']}'),
            subtitle: Text(facts.join('\n')),
            trailing: open == null ? null : Icon(open! ? Icons.expand_less : Icons.expand_more),
            onTap: onTap,
          ),
        ),
      ),
    );
  }
}
