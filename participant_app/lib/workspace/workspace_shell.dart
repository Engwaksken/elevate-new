import 'dart:async';

import 'package:flutter/material.dart';

import '../core/connectivity_banner.dart';
import '../core/notifications_off_banner.dart';
import '../core/formatters.dart';
import '../core/theme/app_theme.dart';
import '../screens/about_screen.dart';
import '../screens/change_password_screen.dart';
import '../screens/login_screen.dart';
import '../services/api_service.dart';
import '../services/auth_flow.dart';
import '../services/notification_service.dart';
import '../services/workspace_api.dart';
import '../widgets/adaptive_navigation.dart';
import '../widgets/feedback.dart';
import '../widgets/fingerprint_tile.dart';
import '../widgets/progress_widgets.dart';
import '../widgets/state_views.dart';
import 'home_folds.dart';
import 'kpi_screens.dart';
import 'leave_calendar_screen.dart';
import 'meal_screens.dart';
import 'org_chart_screen.dart';
import 'partner_screens.dart';
import 'staff_screens.dart';
import 'weekly_report_screens.dart';
import 'workspace_notifications.dart';
import 'workspace_widgets.dart';

/// Places a staff member, mentor or employer can go in the app.
enum WorkspacePlace {
  home('Home', 'Home', Icons.space_dashboard_outlined, Icons.space_dashboard),
  tasks('My tasks', 'Tasks', Icons.task_alt_outlined, Icons.task_alt),
  weeklyReports('My weekly report', 'Weekly', Icons.event_note_outlined, Icons.event_note),
  teamWeeklyReports('Team weekly reports', 'Team', Icons.rate_review_outlined, Icons.rate_review),
  kpis('My KPIs', 'KPIs', Icons.track_changes_outlined, Icons.track_changes),
  staffKpis('Staff KPIs', 'Staff KPIs', Icons.groups_outlined, Icons.groups),
  orgChart('Org Chart', 'Org Chart', Icons.account_tree_outlined, Icons.account_tree),
  leave('My leave', 'Leave', Icons.beach_access_outlined, Icons.beach_access),
  leaveCalendar('Leave calendar', 'Away', Icons.calendar_month_outlined, Icons.calendar_month),
  mentoring('Mentoring', 'Mentees', Icons.diversity_3_outlined, Icons.diversity_3),
  jobs('My jobs', 'Jobs', Icons.work_outline, Icons.work),
  applicants('Applicants', 'Applicants', Icons.person_search_outlined, Icons.person_search),
  approvals('Leave to approve', 'Approvals', Icons.fact_check_outlined, Icons.fact_check),
  clearances('Exit clearances', 'Clearances', Icons.door_front_door_outlined, Icons.door_front_door),
  complaints('My complaints', 'Complaints', Icons.forum_outlined, Icons.forum),
  signatures('Documents to sign', 'Sign', Icons.draw_outlined, Icons.draw),
  meal('MEAL dashboard', 'MEAL', Icons.insights_outlined, Icons.insights),
  learning('Learning dashboard', 'Learning', Icons.school_outlined, Icons.school),
  reports('MEAL reports', 'Reports', Icons.description_outlined, Icons.description),
  stories('Success stories', 'Stories', Icons.auto_awesome_outlined, Icons.auto_awesome),
  notifications('Notifications', 'Alerts', Icons.notifications_outlined, Icons.notifications);

  const WorkspacePlace(this.title, this.label, this.icon, this.selectedIcon);

  final String title;
  final String label;
  final IconData icon;
  final IconData selectedIcon;
}

/// Root of the app for staff, mentors and employers. Bottom tabs depend on
/// what the account is (one account can be staff and a mentor); everything
/// else is in the menu.
class WorkspaceShell extends StatefulWidget {
  const WorkspaceShell({super.key});

  @override
  State<WorkspaceShell> createState() => _WorkspaceShellState();
}

class _WorkspaceShellState extends State<WorkspaceShell> {
  List<String> _audiences = const [];
  Map<String, dynamic>? _user;
  int _index = 0;
  int _unread = 0;
  Map<String, bool> _access = const {};
  StreamSubscription<String>? _notificationSubscription;
  final _homeKey = GlobalKey<_WorkspaceHomeState>();

  bool get _staff => _audiences.contains('staff');
  bool get _mentor => _audiences.contains('mentor');
  bool get _employer => _audiences.contains('employer');

  List<WorkspacePlace> get _tabs => [
        WorkspacePlace.home,
        if (_staff) ...[WorkspacePlace.tasks, WorkspacePlace.leave],
        if (_mentor) WorkspacePlace.mentoring,
        if (_employer) ...[WorkspacePlace.jobs, WorkspacePlace.applicants],
      ].take(5).toList();

  @override
  void initState() {
    super.initState();
    _loadAccount();
    _notificationSubscription = NotificationService.instance.destinationStream.listen(_openFromNotification);
    final pending = NotificationService.instance.consumePendingDestination();
    if (pending != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _openFromNotification(pending));
    }
  }

  @override
  void dispose() {
    _notificationSubscription?.cancel();
    super.dispose();
  }

  Future<void> _loadAccount() async {
    final audiences = await ApiService.instance.audiences();
    final user = await ApiService.instance.currentUser();
    if (mounted) {
      setState(() {
        _audiences = audiences;
        _user = user;
      });
    }
  }

  /// Called by the home screen after each load.
  void _onHome(Map<String, dynamic> data) {
    final user = data['user'];
    final audiences = user is Map ? (user['audiences'] as List?)?.map((e) => '$e').toList() : null;
    setState(() {
      _unread = intOf(data['unread_notifications']);
      final access = data['access'];
      if (access is Map) _access = {for (final e in access.entries) '${e.key}': e.value == true};
      if (user is Map) _user = Map<String, dynamic>.from(user);
      if (audiences != null && audiences.isNotEmpty && audiences.join(',') != _audiences.join(',')) {
        _audiences = audiences;
        _index = 0;
      }
    });
  }

  void _open(WorkspacePlace place) {
    final tab = _tabs.indexOf(place);
    if (tab >= 0) {
      setState(() => _index = tab);
      return;
    }
    final screen = screenForPlace(place);
    if (screen == null) return;
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen)).then((_) => _homeKey.currentState?.reload());
  }

  /// A tapped push notification: open the matching place.
  void _openFromNotification(String destination) {
    if (!mounted) return;
    Navigator.of(context).popUntil((route) => route.isFirst);
    _open(placeForNotification(destination, _audiences));
  }

  Future<void> _signOut() async {
    final confirmed = await confirmDialog(
      context,
      title: 'Sign out?',
      message: 'You will need your email and password to sign in again.',
      confirmLabel: 'Sign out',
      destructive: true,
    );
    if (!confirmed || !mounted) return;

    await AuthFlow.signOut();
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(MaterialPageRoute(builder: (_) => const LoginScreen()), (_) => false);
  }

  @override
  Widget build(BuildContext context) {
    final tabs = _tabs;
    if (_index >= tabs.length) _index = 0;
    final place = tabs[_index];
    final pages = [
      for (final t in tabs)
        switch (t) {
          WorkspacePlace.home => _WorkspaceHome(key: _homeKey, onOpen: _open, onLoaded: _onHome),
          WorkspacePlace.tasks => const TasksScreen(),
          WorkspacePlace.leave => const LeaveScreen(),
          WorkspacePlace.mentoring => const MentoringScreen(),
          WorkspacePlace.jobs => const EmployerJobsScreen(),
          WorkspacePlace.applicants => const ApplicationsScreen(),
          _ => const SizedBox.shrink(),
        },
    ];
    final destinations = [
      for (final t in tabs) AdaptiveDestination(icon: t.icon, selectedIcon: t.selectedIcon, label: t.label, tooltip: t.title),
    ];
    void select(int i) => setState(() => _index = i);

    return Scaffold(
      drawer: _WorkspaceDrawer(
        name: _user?['name']?.toString(),
        email: _user?['email']?.toString(),
        roleLabel: _audiences.map(humanise).join(' · '),
        staff: _staff,
        access: _access,
        onOpen: (p) {
          Navigator.of(context).pop();
          _open(p);
        },
        onPassword: () {
          Navigator.of(context).pop();
          Navigator.of(context).push(MaterialPageRoute(builder: (_) => const ChangePasswordScreen()));
        },
        onWebsite: () {
          Navigator.of(context).pop();
          openWebsite(context, null);
        },
        onAbout: () {
          Navigator.of(context).pop();
          Navigator.of(context).push(MaterialPageRoute(builder: (_) => const AboutScreen()));
        },
        onSignOut: () {
          Navigator.of(context).pop();
          _signOut();
        },
      ),
      appBar: AppBar(
        title: Text(place.title),
        actions: [
          IconButton(
            tooltip: _unread == 0 ? 'Notifications' : 'Notifications, $_unread unread',
            onPressed: () => _open(WorkspacePlace.notifications),
            icon: Badge(
              isLabelVisible: _unread > 0,
              label: Text(_unread > 99 ? '99+' : '$_unread'),
              child: const Icon(Icons.notifications_outlined),
            ),
          ),
          const SizedBox(width: 4),
        ],
      ),
      body: Column(
        children: [
          const ConnectivityBanner(),
          const NotificationsOffBanner(),
          Expanded(
            child: AdaptiveNavigation(
              selectedIndex: _index,
              onSelected: select,
              destinations: destinations,
              // Several tabs have an Add button, and they are all built at once: no shared animation tag.
              body: HeroMode(enabled: false, child: IndexedStack(index: _index, children: pages)),
            ),
          ),
        ],
      ),
      bottomNavigationBar: tabs.length < 2
          ? null
          : AdaptiveNavigation.bottomBar(context, destinations: destinations, selectedIndex: _index, onSelected: select),
    );
  }
}

/// [place] as a page of its own, or null for home.
Widget? screenForPlace(WorkspacePlace place) {
  Widget titled(Widget body) => Scaffold(appBar: AppBar(title: Text(place.title)), body: body);
  return switch (place) {
    WorkspacePlace.home => null,
    WorkspacePlace.tasks => titled(const TasksScreen()),
    WorkspacePlace.leave => titled(const LeaveScreen()),
    WorkspacePlace.leaveCalendar => const LeaveCalendarScreen(),
    WorkspacePlace.mentoring => titled(const MentoringScreen()),
    WorkspacePlace.jobs => titled(const EmployerJobsScreen()),
    WorkspacePlace.applicants => titled(const ApplicationsScreen()),
    WorkspacePlace.weeklyReports => const MyWeeklyReportScreen(),
    WorkspacePlace.teamWeeklyReports => const TeamWeeklyReportsScreen(),
    WorkspacePlace.kpis => const MyKpisScreen(),
    WorkspacePlace.staffKpis => const StaffKpisScreen(),
    WorkspacePlace.orgChart => const OrgChartScreen(),
    WorkspacePlace.approvals => const LeaveApprovalsScreen(),
    WorkspacePlace.clearances => const ExitClearancesScreen(),
    WorkspacePlace.complaints => const ComplaintsScreen(),
    WorkspacePlace.signatures => const DocumentsToSignScreen(),
    WorkspacePlace.meal => const MealDashboardScreen(),
    WorkspacePlace.learning => const LearningDashboardScreen(),
    WorkspacePlace.reports => const MealReportsScreen(),
    WorkspacePlace.stories => const SuccessStoriesScreen(),
    WorkspacePlace.notifications => const WorkspaceNotificationsScreen(),
  };
}

/// The app screen for a "Waiting for your response" link, or null when only
/// the website has it.
WorkspacePlace? placeForWork(String path) => switch (Uri.tryParse(path)?.path) {
      '/admin/hr/leave' => WorkspacePlace.approvals,
      '/hr/leave-calendar' => WorkspacePlace.leaveCalendar,
      '/staff/hr' => WorkspacePlace.leave,
      '/staff/exit-clearances' => WorkspacePlace.clearances,
      '/staff/signatures' => WorkspacePlace.signatures,
      '/staff/weekly-reports' => WorkspacePlace.weeklyReports,
      '/staff/weekly-reports/team' => WorkspacePlace.teamWeeklyReports,
      _ => null,
    };

/// Which place a notification (type / destination) belongs to.
WorkspacePlace placeForNotification(String destination, List<String> audiences) {
  final v = destination.toLowerCase();
  // The morning reminder lists tasks, requests and priorities: the home screen shows all three.
  if (v.contains('daily_reminder')) return WorkspacePlace.home;
  if (v.contains('weekly-reports')) return v.contains('weekly-reports/team') ? WorkspacePlace.teamWeeklyReports : WorkspacePlace.weeklyReports;
  if (v.contains('success_story') || v.contains('story')) return WorkspacePlace.stories;
  if (v.contains('meal_report') || v.contains('meal')) return WorkspacePlace.reports;
  if (v.contains('clearance') || v.contains('exit')) return WorkspacePlace.clearances;
  if (v.contains('complaint')) return WorkspacePlace.complaints;
  if (v.contains('esign') || v.contains('signature')) return WorkspacePlace.signatures;
  if (v.contains('leave')) {
    return v.contains('approv') || v.contains('submitted') || v.contains('document') || v.contains('withdrawn') || v.contains('cancellation')
        ? WorkspacePlace.approvals
        : WorkspacePlace.leave;
  }
  if (v.contains('kpi') && audiences.contains('staff')) return WorkspacePlace.kpis;
  if (v.contains('task')) return WorkspacePlace.tasks;
  if (v.contains('mentor') && audiences.contains('mentor')) return WorkspacePlace.mentoring;
  if ((v.contains('application') || v.contains('applicant')) && audiences.contains('employer')) return WorkspacePlace.applicants;
  if (v.contains('job') && audiences.contains('employer')) return WorkspacePlace.jobs;
  return WorkspacePlace.notifications;
}

/* ====================================================================== home */

class _WorkspaceHome extends StatefulWidget {
  const _WorkspaceHome({super.key, required this.onOpen, required this.onLoaded});

  final ValueChanged<WorkspacePlace> onOpen;
  final ValueChanged<Map<String, dynamic>> onLoaded;

  @override
  State<_WorkspaceHome> createState() => _WorkspaceHomeState();
}

class _WorkspaceHomeState extends State<_WorkspaceHome> {
  final _loader = GlobalKey<WorkspaceLoaderState>();

  Future<void> reload() async => _loader.currentState?.reload();

  Future<Map<String, dynamic>> _load() async {
    final data = await WorkspaceApi.instance.home();
    if (mounted) widget.onLoaded(data);
    return data;
  }

  @override
  Widget build(BuildContext context) {
    return WorkspaceLoader(
      key: _loader,
      load: _load,
      builder: (context, data, reload) {
        final user = data['user'] is Map ? Map<String, dynamic>.from(data['user']) : <String, dynamic>{};
        final audiences = ((user['audiences'] as List?) ?? const []).map((e) => '$e').toList();
        final counts = data['counts'] is Map ? Map<String, dynamic>.from(data['counts']) : <String, dynamic>{};
        final access = data['access'] is Map ? Map<String, dynamic>.from(data['access']) : <String, dynamic>{};
        final firstName = '${user['name'] ?? ''}'.split(' ').first;

        final cards = <_Attention>[
          if (audiences.contains('staff')) ...[
            _Attention('Tasks due', intOf(counts['tasks_open']), intOf(counts['tasks_overdue']) > 0 ? '${counts['tasks_overdue']} overdue' : 'Today and earlier', Icons.task_alt, WorkspacePlace.tasks,
                tone: intOf(counts['tasks_overdue']) > 0 ? PillTone.danger : null),
            _Attention('Leave to approve', intOf(counts['leave_to_approve']), 'Your team and HR', Icons.fact_check_outlined, WorkspacePlace.approvals, hideWhenZero: true),
            _Attention('Exit clearances', intOf(counts['clearances_to_sign']), 'Waiting for your signature', Icons.door_front_door_outlined, WorkspacePlace.clearances, hideWhenZero: true),
            _Attention('Documents to sign', intOf(counts['documents_to_sign']), 'E-signatures', Icons.draw_outlined, WorkspacePlace.signatures, hideWhenZero: true),
          ],
          if (audiences.contains('mentor')) ...[
            _Attention('Mentees', intOf(counts['mentees']), 'Active and pending', Icons.diversity_3, WorkspacePlace.mentoring),
            _Attention('Upcoming sessions', intOf(counts['sessions_upcoming']), 'Scheduled', Icons.event, WorkspacePlace.mentoring),
          ],
          if (audiences.contains('employer')) ...[
            _Attention('Open jobs', intOf(counts['jobs_open']), 'Published', Icons.work_outline, WorkspacePlace.jobs),
            _Attention('New applicants', intOf(counts['applications_new']), 'To review', Icons.person_search, WorkspacePlace.applicants),
          ],
        ].where((c) => !(c.hideWhenZero && c.count == 0)).toList();

        return RefreshableList(children: [
          Text('${greetingFor(DateTime.now())}${firstName.isEmpty ? '' : ', $firstName'}', style: Theme.of(context).textTheme.headlineSmall),
          const SizedBox(height: AppSpacing.xs),
          Text('Here is what needs your attention.', style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant)),
          const SizedBox(height: AppSpacing.lg),
          ResponsiveGrid(children: [
            for (final (i, c) in cards.indexed)
              _AttentionCard(card: c, accent: StatAccent.at(i), onTap: () => widget.onOpen(c.place)),
          ]),
          if (audiences.contains('staff')) ...[
            const SizedBox(height: AppSpacing.md),
            HomeFolds(
              today: data['today'] is Map ? Map<String, dynamic>.from(data['today']) : null,
              work: listOf(data['my_work']),
              onOpenTasks: () => widget.onOpen(WorkspacePlace.tasks),
              onOpenWork: (path) {
                final place = placeForWork(path);
                place == null ? openWebsite(context, path) : widget.onOpen(place);
              },
            ),
            const SectionHeader(title: 'Quick actions'),
            Wrap(spacing: AppSpacing.sm, runSpacing: AppSpacing.sm, children: [
              ActionChip(avatar: const Icon(Icons.add_task, size: 18), label: const Text('Add a task'), onPressed: () => widget.onOpen(WorkspacePlace.tasks)),
              ActionChip(avatar: const Icon(Icons.event_available, size: 18), label: const Text('Apply for leave'), onPressed: () => widget.onOpen(WorkspacePlace.leave)),
              if (access['weekly_reports'] == true)
                ActionChip(avatar: const Icon(Icons.event_note_outlined, size: 18), label: const Text('Weekly report'), onPressed: () => widget.onOpen(WorkspacePlace.weeklyReports)),
              if (access['kpis'] == true)
                ActionChip(avatar: const Icon(Icons.track_changes, size: 18), label: const Text('My KPIs'), onPressed: () => widget.onOpen(WorkspacePlace.kpis)),
              if (access['staff_kpis'] == true)
                ActionChip(avatar: const Icon(Icons.groups_outlined, size: 18), label: const Text('Set staff KPIs'), onPressed: () => widget.onOpen(WorkspacePlace.staffKpis)),
              if (access['org_chart'] == true)
                ActionChip(avatar: const Icon(Icons.account_tree_outlined, size: 18), label: const Text('Org Chart'), onPressed: () => widget.onOpen(WorkspacePlace.orgChart)),
              ActionChip(avatar: const Icon(Icons.forum_outlined, size: 18), label: const Text('Raise a complaint'), onPressed: () => widget.onOpen(WorkspacePlace.complaints)),
            ]),
          ],
          if (audiences.contains('staff')) ...[
            const SectionHeader(title: 'MEAL and learning'),
            Card(
              child: Column(children: [
                for (final p in [
                  if (access['meal'] == true) WorkspacePlace.meal,
                  if (access['learning'] == true) WorkspacePlace.learning,
                  if (access['meal'] == true) WorkspacePlace.reports,
                  WorkspacePlace.stories,
                ])
                  ListTile(
                    leading: Icon(p.icon),
                    title: Text(p.title),
                    subtitle: Text(switch (p) {
                      WorkspacePlace.meal => 'Impact, programmes, projects, indicators',
                      WorkspacePlace.learning => 'Attendance and dropouts against enrolment',
                      WorkspacePlace.reports => 'Monthly, quarterly, annual and more',
                      _ => 'Record a participant\'s story of change',
                    }),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => widget.onOpen(p),
                  ),
              ]),
            ),
          ],
          const SizedBox(height: AppSpacing.md),
          OutlinedButton.icon(
            onPressed: () => openWebsite(context, data['web_home']?.toString()),
            icon: const Icon(Icons.open_in_browser),
            label: const Text('Open the full workspace on the website'),
          ),
        ]);
      },
    );
  }
}

class _Attention {
  const _Attention(this.label, this.count, this.hint, this.icon, this.place, {this.hideWhenZero = false, this.tone});

  final String label;
  final int count;
  final String hint;
  final IconData icon;
  final WorkspacePlace place;
  final bool hideWhenZero;

  /// Set when the count needs attention, such as overdue tasks.
  final PillTone? tone;
}

class _AttentionCard extends StatelessWidget {
  const _AttentionCard({required this.card, required this.accent, required this.onTap});

  final _Attention card;
  final StatAccent accent;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => StatCard(
        icon: card.icon,
        value: '${card.count}',
        label: card.label,
        caption: card.hint,
        accent: accent,
        tone: card.tone,
        compact: true,
        semanticsLabel: '${card.label}: ${card.count}. ${card.hint}',
        onTap: onTap,
      );
}

/* ==================================================================== drawer */

class _WorkspaceDrawer extends StatelessWidget {
  const _WorkspaceDrawer({
    required this.name,
    required this.email,
    required this.roleLabel,
    required this.staff,
    this.access = const {},
    required this.onOpen,
    required this.onPassword,
    required this.onWebsite,
    required this.onAbout,
    required this.onSignOut,
  });

  final String? name;
  final String? email;
  final String roleLabel;
  final bool staff;
  final Map<String, bool> access;
  final ValueChanged<WorkspacePlace> onOpen;
  final VoidCallback onPassword;
  final VoidCallback onWebsite;
  final VoidCallback onAbout;
  final VoidCallback onSignOut;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    ListTile item(WorkspacePlace p) => ListTile(leading: Icon(p.icon), title: Text(p.title), onTap: () => onOpen(p));

    return NavigationDrawer(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.xl, AppSpacing.lg, AppSpacing.lg, AppSpacing.md),
          child: Row(children: [
            CircleAvatar(radius: 26, backgroundColor: scheme.primaryContainer, child: Text(initialsOf(name), style: TextStyle(color: scheme.onPrimaryContainer))),
            const SizedBox(width: AppSpacing.md),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(name ?? '', style: Theme.of(context).textTheme.titleMedium, overflow: TextOverflow.ellipsis),
                if (email != null) Text(email!, style: Theme.of(context).textTheme.bodySmall, overflow: TextOverflow.ellipsis),
                if (roleLabel.isNotEmpty) Text(roleLabel, style: Theme.of(context).textTheme.labelSmall?.copyWith(color: scheme.primary)),
              ]),
            ),
          ]),
        ),
        const Divider(),
        if (staff) ...[
          if (access['weekly_reports'] == true) item(WorkspacePlace.weeklyReports),
          if (access['team_weekly_reports'] == true) item(WorkspacePlace.teamWeeklyReports),
          if (access['kpis'] == true) item(WorkspacePlace.kpis),
          if (access['staff_kpis'] == true) item(WorkspacePlace.staffKpis),
          if (access['org_chart'] == true) item(WorkspacePlace.orgChart),
          if (access['leave_calendar'] == true) item(WorkspacePlace.leaveCalendar),
          item(WorkspacePlace.approvals),
          item(WorkspacePlace.clearances),
          item(WorkspacePlace.signatures),
          item(WorkspacePlace.complaints),
          const Divider(),
          if (access['meal'] == true) item(WorkspacePlace.meal),
          if (access['learning'] == true) item(WorkspacePlace.learning),
          if (access['meal'] == true) item(WorkspacePlace.reports),
          item(WorkspacePlace.stories),
          const Divider(),
        ],
        item(WorkspacePlace.notifications),
        ListTile(leading: const Icon(Icons.open_in_browser), title: const Text('Open the website'), onTap: onWebsite),
        ListTile(leading: const Icon(Icons.lock_outline), title: const Text('Change password'), onTap: onPassword),
        const FingerprintTile(),
        ListTile(leading: const Icon(Icons.info_outline), title: const Text('About'), onTap: onAbout),
        const Divider(),
        ListTile(leading: Icon(Icons.logout, color: scheme.error), title: Text('Sign out', style: TextStyle(color: scheme.error)), onTap: onSignOut),
      ],
    );
  }
}
