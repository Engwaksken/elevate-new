import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/formatters.dart';
import '../core/theme/app_theme.dart';
import '../services/workspace_api.dart';
import '../widgets/state_views.dart';
import 'workspace_widgets.dart';

WorkspaceApi get _api => WorkspaceApi.instance;

/* ================================================================= mentoring */

class MentoringScreen extends StatefulWidget {
  const MentoringScreen({super.key});

  @override
  State<MentoringScreen> createState() => _MentoringScreenState();
}

class _MentoringScreenState extends State<MentoringScreen> {
  final _loader = GlobalKey<WorkspaceLoaderState>();
  Map<String, dynamic> _last = const {};

  Future<void> _schedule({Map<String, dynamic>? mentee}) async {
    final mentees = listOf(_last['mentees']);
    if (mentees.isEmpty) return;
    var matchId = intOf((mentee ?? mentees.first)['match_id']);
    final title = TextEditingController(text: 'Mentorship session');
    final agenda = TextEditingController();
    final venue = TextEditingController();
    final link = TextEditingController();
    DateTime? when;
    var duration = 60;

    await showFormSheet(
      context,
      title: 'Schedule a session',
      submitLabel: 'Schedule',
      fields: (context, setState, errors) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          DropdownButtonFormField<int>(
            initialValue: matchId,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'Mentee'),
            items: [for (final m in mentees) DropdownMenuItem(value: intOf(m['match_id']), child: Text('${m['name']}'))],
            onChanged: (v) => setState(() => matchId = v ?? matchId),
          ),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: title, decoration: InputDecoration(labelText: 'Title', errorText: errors['title'])),
          const SizedBox(height: AppSpacing.md),
          DateField(label: 'Date and time', value: when, withTime: true, firstDate: DateTime.now(), errorText: errors['scheduled_at'], onChanged: (d) => setState(() => when = d)),
          const SizedBox(height: AppSpacing.md),
          DropdownButtonFormField<int>(
            initialValue: duration,
            decoration: const InputDecoration(labelText: 'Length'),
            items: [for (final m in const [30, 45, 60, 90, 120]) DropdownMenuItem(value: m, child: Text(minutesLabel(m) ?? '$m min'))],
            onChanged: (v) => setState(() => duration = v ?? 60),
          ),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: venue, decoration: const InputDecoration(labelText: 'Venue (optional)')),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: link, keyboardType: TextInputType.url, decoration: InputDecoration(labelText: 'Meeting link (optional)', errorText: errors['meeting_link'])),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: agenda, maxLines: 3, decoration: const InputDecoration(labelText: 'Agenda (optional)')),
        ],
      ),
      onSubmit: (errors) async {
        if (when == null) {
          errors['scheduled_at'] = 'Choose the date and time.';
          return false;
        }
        return submitSheet(
          context,
          errors,
          () => _api.scheduleSession(matchId, {
            'title': title.text.trim(),
            'scheduled_at': apiDateTime(when!),
            'duration_minutes': duration,
            if (venue.text.trim().isNotEmpty) 'venue': venue.text.trim(),
            if (link.text.trim().isNotEmpty) 'meeting_link': link.text.trim(),
            if (agenda.text.trim().isNotEmpty) 'agenda': agenda.text.trim(),
          }),
          onDone: () async => _loader.currentState?.reload(),
        );
      },
    );
  }

  Future<void> _complete(Map<String, dynamic> session) async {
    final notes = TextEditingController();
    final actions = TextEditingController();
    var menteeAttended = true;
    await showFormSheet(
      context,
      title: 'Complete session',
      submitLabel: 'Save',
      fields: (context, setState, errors) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text('${session['title']} with ${session['mentee']}', style: Theme.of(context).textTheme.titleMedium),
          SwitchListTile(contentPadding: EdgeInsets.zero, value: menteeAttended, onChanged: (v) => setState(() => menteeAttended = v), title: const Text('The mentee attended')),
          TextField(controller: notes, maxLines: 4, decoration: const InputDecoration(labelText: 'Session notes')),
          const SizedBox(height: AppSpacing.md),
          TextField(controller: actions, maxLines: 3, decoration: const InputDecoration(labelText: 'Agreed actions')),
        ],
      ),
      onSubmit: (errors) => submitSheet(
        context,
        errors,
        () => _api.completeSession(intOf(session['id']), {
          'mentor_attended': true,
          'mentee_attended': menteeAttended,
          if (notes.text.trim().isNotEmpty) 'session_notes': notes.text.trim(),
          if (actions.text.trim().isNotEmpty) 'agreed_actions': actions.text.trim(),
        }),
        onDone: () async => _loader.currentState?.reload(),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(onPressed: () => _schedule(), icon: const Icon(Icons.event), label: const Text('Schedule')),
      body: WorkspaceLoader(
        key: _loader,
        load: () async => _last = await _api.mentoring(),
        builder: (context, data, reload) {
          final mentees = listOf(data['mentees']);
          final sessions = listOf(data['sessions']);
          final now = DateTime.now();
          final upcoming = sessions.where((s) => s['status'] != 'completed' && s['status'] != 'cancelled').toList()
            ..sort((a, b) => '${a['scheduled_at']}'.compareTo('${b['scheduled_at']}'));
          final past = sessions.where((s) => !upcoming.contains(s)).toList();

          return RefreshableList(children: [
            const SectionHeader(title: 'My mentees', padding: EdgeInsets.only(bottom: AppSpacing.sm)),
            if (mentees.isEmpty) const InlineEmpty(icon: Icons.people_outline, message: "You haven't been matched with a mentee yet."),
            for (final m in mentees)
              Card(
                child: ExpansionTile(
                  title: Text('${m['name']}'),
                  subtitle: Text('${humanise(m['status'])} · ${m['sessions']} session${m['sessions'] == 1 ? '' : 's'}'),
                  childrenPadding: const EdgeInsets.fromLTRB(AppSpacing.lg, 0, AppSpacing.lg, AppSpacing.md),
                  expandedCrossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Wrap(spacing: AppSpacing.sm, children: [
                      if ((m['email'] ?? '').toString().isNotEmpty)
                        ActionChip(avatar: const Icon(Icons.email_outlined, size: 18), label: const Text('Email'), onPressed: () => launchUrl(Uri(scheme: 'mailto', path: '${m['email']}'))),
                      if ((m['phone'] ?? '').toString().isNotEmpty)
                        ActionChip(avatar: const Icon(Icons.phone_outlined, size: 18), label: const Text('Call'), onPressed: () => launchUrl(Uri(scheme: 'tel', path: '${m['phone']}'))),
                      ActionChip(avatar: const Icon(Icons.event, size: 18), label: const Text('Schedule'), onPressed: () => _schedule(mentee: m)),
                    ]),
                    const SizedBox(height: AppSpacing.sm),
                    Text('Goals', style: Theme.of(context).textTheme.titleSmall),
                    if (listOf(m['goals']).isEmpty) const Text('No goals set yet.'),
                    for (final g in listOf(m['goals']))
                      Padding(
                        padding: const EdgeInsets.only(top: AppSpacing.xs),
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text('${g['title']} · ${formatNumber(g['progress_percent'])}%'),
                          LinearProgressIndicator(value: ((g['progress_percent'] as num?) ?? 0) / 100),
                        ]),
                      ),
                  ],
                ),
              ),
            const SectionHeader(title: 'Upcoming sessions'),
            if (upcoming.isEmpty) const InlineEmpty(icon: Icons.event_busy_outlined, message: 'No sessions scheduled.'),
            for (final s in upcoming)
              Card(
                child: ListTile(
                  title: Text('${s['title']} · ${s['mentee']}'),
                  subtitle: Text([
                    formatDateTime(s['scheduled_at']) ?? '',
                    if (s['venue'] != null) '${s['venue']}',
                  ].join(' · ')),
                  trailing: Wrap(children: [
                    if ((s['meeting_link'] ?? '').toString().isNotEmpty)
                      IconButton(tooltip: 'Join', icon: const Icon(Icons.videocam_outlined), onPressed: () => launchUrl(Uri.parse('${s['meeting_link']}'), mode: LaunchMode.externalApplication)),
                    if (DateTime.tryParse('${s['scheduled_at']}')?.isBefore(now.add(const Duration(hours: 2))) ?? false)
                      TextButton(onPressed: () => _complete(s), child: const Text('Complete')),
                  ]),
                ),
              ),
            if (past.isNotEmpty) ...[
              const SectionHeader(title: 'Past sessions'),
              for (final s in past.take(20))
                ListTile(
                  title: Text('${s['title']} · ${s['mentee']}'),
                  subtitle: Text(formatDateTime(s['scheduled_at'], withTime: false) ?? ''),
                  trailing: StatusPill(label: humanise(s['status']), tone: toneFor(s['status']?.toString())),
                ),
            ],
          ]);
        },
      ),
    );
  }
}

/* ================================================================== employer */

class EmployerJobsScreen extends StatelessWidget {
  const EmployerJobsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return WorkspaceLoader(
      load: _api.employerJobs,
      builder: (context, data, reload) {
        final employer = data['employer'];
        final jobs = listOf(data['jobs']);
        return RefreshableList(children: [
          if (employer == null)
            NoticeCard(
              icon: Icons.business_outlined,
              message: 'Set up your company profile on the website before posting jobs.',
              actions: [TextButton(onPressed: () => openWebsite(context, '/employer/profile'), child: const Text('Open the website'))],
            )
          else ...[
            Row(children: [
              Expanded(child: Text('${employer['company_name']}', style: Theme.of(context).textTheme.titleMedium)),
              TextButton.icon(onPressed: () => openWebsite(context, '/employer/jobs'), icon: const Icon(Icons.add), label: const Text('Post a job')),
            ]),
            if (jobs.isEmpty) const InlineEmpty(icon: Icons.work_outline, message: 'No job posts yet.'),
            for (final j in jobs)
              Card(
                child: ListTile(
                  title: Text('${j['title']}'),
                  subtitle: Text([
                    if ((j['location'] ?? '').toString().isNotEmpty) '${j['location']}',
                    if (j['deadline'] != null) 'Closes ${formatDateTime(j['deadline'], withTime: false)}',
                    '${j['applications']} applicant${j['applications'] == 1 ? '' : 's'}',
                  ].join(' · ')),
                  trailing: StatusPill(label: '${j['status_label']}', tone: toneFor(j['status']?.toString())),
                  onTap: () => Navigator.of(context).push(MaterialPageRoute(
                    builder: (_) => ApplicationsScreen(jobId: intOf(j['id']), title: '${j['title']}'),
                  )),
                ),
              ),
          ],
        ]);
      },
    );
  }
}

class ApplicationsScreen extends StatelessWidget {
  const ApplicationsScreen({super.key, this.jobId, this.title});

  final int? jobId;
  final String? title;

  Future<void> _changeStatus(BuildContext context, Map<String, dynamic> a, List<Map<String, dynamic>> statuses, Future<void> Function() reload) async {
    var status = '${a['status']}';
    if (!statuses.any((s) => s['key'] == status)) status = '${statuses.first['key']}';
    final notes = TextEditingController();
    await showFormSheet(
      context,
      title: 'Update ${a['name']}',
      submitLabel: 'Save',
      fields: (context, setState, errors) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          RadioGroup<String>(
            groupValue: status,
            onChanged: (v) => setState(() => status = v ?? status),
            child: Column(children: [
              for (final s in statuses) RadioListTile<String>(contentPadding: EdgeInsets.zero, value: '${s['key']}', title: Text('${s['label']}')),
            ]),
          ),
          TextField(controller: notes, maxLines: 2, decoration: const InputDecoration(labelText: 'Notes (optional)')),
        ],
      ),
      onSubmit: (errors) => submitSheet(context, errors, () => _api.setApplicationStatus(intOf(a['id']), status, notes: notes.text), onDone: reload),
    );
  }

  @override
  Widget build(BuildContext context) {
    final body = WorkspaceLoader(
      load: () => _api.applications(jobId: jobId),
      builder: (context, data, reload) {
        final statuses = listOf(data['statuses']);
        final apps = listOf(data['applications']);
        return RefreshableList(children: [
          if (apps.isEmpty) const InlineEmpty(icon: Icons.person_search_outlined, message: 'No applications yet.'),
          for (final a in apps)
            Card(
              child: ListTile(
                title: Text('${a['name']}'),
                subtitle: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (jobId == null) Text('${a['job']}'),
                    Text('Applied ${relativeTime(a['applied_at'])}'),
                    const SizedBox(height: AppSpacing.xs),
                    StatusPill(label: '${a['status_label']}', tone: toneFor(a['status']?.toString())),
                  ],
                ),
                isThreeLine: true,
                trailing: PopupMenuButton<String>(
                  tooltip: 'Applicant actions',
                  onSelected: (v) {
                    if (v == 'status') _changeStatus(context, a, statuses, reload);
                    if (v == 'email') launchUrl(Uri(scheme: 'mailto', path: '${a['email']}'));
                    if (v == 'call') launchUrl(Uri(scheme: 'tel', path: '${a['phone']}'));
                  },
                  itemBuilder: (_) => [
                    const PopupMenuItem(value: 'status', child: Text('Change status')),
                    if ((a['email'] ?? '').toString().isNotEmpty) const PopupMenuItem(value: 'email', child: Text('Email')),
                    if ((a['phone'] ?? '').toString().isNotEmpty) const PopupMenuItem(value: 'call', child: Text('Call')),
                  ],
                ),
                onTap: () => _changeStatus(context, a, statuses, reload),
              ),
            ),
        ]);
      },
    );

    if (jobId == null) return body;
    return Scaffold(appBar: AppBar(title: Text(title ?? 'Applicants')), body: body);
  }
}
