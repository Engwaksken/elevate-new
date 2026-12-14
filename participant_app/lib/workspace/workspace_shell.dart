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
import '../widgets/state_views.dart';
import 'meal_screens.dart';
import 'partner_screens.dart';
import 'staff_screens.dart';
import 'workspace_widgets.dart';

/// Places a staff member, mentor or employer can go in the app.
enum WorkspacePlace {
  home('Home', 'Home', Icons.space_dashboard_outlined, Icons.space_dashboard),
  tasks('My tasks', 'Tasks', Icons.task_alt_outlined, Icons.task_alt),
  leave('My leave', 'Leave', Icons.beach_access_outlined, Icons.beach_access),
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
    final Widget screen = switch (place) {
      WorkspacePlace.approvals => const LeaveApprovalsScreen(),
      WorkspacePlace.clearances => const ExitClearancesScreen(),
      WorkspacePlace.complaints => const ComplaintsScreen(),
      WorkspacePlace.signatures => const DocumentsToSignScreen(),
      WorkspacePlace.notifications => const WorkspaceNotificationsScreen(),
      WorkspacePlace.meal => const MealDashboardScreen(),
      WorkspacePlace.learning => const LearningDashboardScreen(),
      WorkspacePlace.reports => const MealReportsScreen(),
      WorkspacePlace.stories => const SuccessStoriesScreen(),
      WorkspacePlace.tasks => _titled(place, const TasksScreen()),
      WorkspacePlace.leave => _titled(place, const LeaveScreen()),
      WorkspacePlace.mentoring => _titled(place, const MentoringScreen()),
      WorkspacePlace.jobs => _titled(place, const EmployerJobsScreen()),
      WorkspacePlace.applicants => _titled(place, const ApplicationsScreen()),
      WorkspacePlace.home => const SizedBox.shrink(),
    };
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen)).then((_) => _homeKey.currentState?.reload());
  }

  Widget _titled(WorkspacePlace place, Widget body) => Scaffold(appBar: AppBar(title: Text(place.title)), body: body);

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
              body: IndexedStack(index: _index, children: pages),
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

/// Which place a notification (type / destination) belongs to.
WorkspacePlace placeForNotification(String destination, List<String> audiences) {
  final v = destination.toLowerCase();
  // The morning reminder lists tasks, requests and priorities: the home screen shows all three.
  if (v.contains('daily_reminder')) return WorkspacePlace.home;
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
            _Attention('Tasks due', intOf(counts['tasks_open']), intOf(counts['tasks_overdue']) > 0 ? '${counts['tasks_overdue']} overdue' : 'Today and earlier', Icons.task_alt, WorkspacePlace.tasks),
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

        final myWork = listOf(data['my_work']).where((i) => intOf(i['value']) > 0 && i['path'] != null).toList();

        return RefreshableList(children: [
          Text('${greetingFor(DateTime.now())}${firstName.isEmpty ? '' : ', $firstName'}', style: Theme.of(context).textTheme.headlineSmall),
          const SizedBox(height: AppSpacing.xs),
          Text('Here is what needs your attention.', style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant)),
          const SizedBox(height: AppSpacing.lg),
          LayoutBuilder(builder: (context, constraints) {
            final columns = constraints.maxWidth > 560 ? 3 : 2;
            final width = (constraints.maxWidth - (columns - 1) * AppSpacing.sm) / columns;
            return Wrap(
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.sm,
              children: [for (final c in cards) SizedBox(width: width, child: _AttentionCard(card: c, onTap: () => widget.onOpen(c.place)))],
            );
          }),
          if (audiences.contains('staff')) ...[
            const SectionHeader(title: 'Quick actions'),
            Wrap(spacing: AppSpacing.sm, runSpacing: AppSpacing.sm, children: [
              ActionChip(avatar: const Icon(Icons.add_task, size: 18), label: const Text('Add a task'), onPressed: () => widget.onOpen(WorkspacePlace.tasks)),
              ActionChip(avatar: const Icon(Icons.event_available, size: 18), label: const Text('Apply for leave'), onPressed: () => widget.onOpen(WorkspacePlace.leave)),
              ActionChip(avatar: const Icon(Icons.forum_outlined, size: 18), label: const Text('Raise a complaint'), onPressed: () => widget.onOpen(WorkspacePlace.complaints)),
            ]),
          ],
          if (myWork.isNotEmpty) ...[
            const SectionHeader(title: 'More on the website'),
            Card(
              child: Column(children: [
                for (final item in myWork)
                  ListTile(
                    title: Text('${item['label']}'),
                    trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                      Text('${item['value']}', style: Theme.of(context).textTheme.titleMedium),
                      const SizedBox(width: AppSpacing.sm),
                      const Icon(Icons.open_in_new, size: 18),
                    ]),
                    onTap: () => openWebsite(context, '${item['path']}'),
                  ),
              ]),
            ),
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
  const _Attention(this.label, this.count, this.hint, this.icon, this.place, {this.hideWhenZero = false});

  final String label;
  final int count;
  final String hint;
  final IconData icon;
  final WorkspacePlace place;
  final bool hideWhenZero;
}

class _AttentionCard extends StatelessWidget {
  const _AttentionCard({required this.card, required this.onTap});

  final _Attention card;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Card(
      margin: EdgeInsets.zero,
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.md),
        onTap: onTap,
        child: Semantics(
          button: true,
          label: '${card.label}: ${card.count}. ${card.hint}',
          excludeSemantics: true,
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.md),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(card.icon, color: scheme.primary),
                const SizedBox(height: AppSpacing.sm),
                Text('${card.count}', style: Theme.of(context).textTheme.headlineMedium),
                Text(card.label, style: Theme.of(context).textTheme.titleSmall),
                Text(card.hint, style: Theme.of(context).textTheme.bodySmall?.copyWith(color: scheme.onSurfaceVariant)),
              ],
            ),
          ),
        ),
      ),
    );
  }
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
        ListTile(leading: const Icon(Icons.info_outline), title: const Text('About'), onTap: onAbout),
        const Divider(),
        ListTile(leading: Icon(Icons.logout, color: scheme.error), title: Text('Sign out', style: TextStyle(color: scheme.error)), onTap: onSignOut),
      ],
    );
  }
}

/* ============================================================= notifications */

class WorkspaceNotificationsScreen extends StatelessWidget {
  const WorkspaceNotificationsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final loader = GlobalKey<WorkspaceLoaderState>();
    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifications'),
        actions: [
          TextButton(
            onPressed: () => runWorkspaceAction(context, () async {
              await WorkspaceApi.instance.markAllNotificationsRead();
              return {'message': 'All marked as read.'};
            }, onDone: () async => loader.currentState?.reload()),
            child: const Text('Mark all read'),
          ),
        ],
      ),
      body: WorkspaceLoader(
        key: loader,
        load: WorkspaceApi.instance.notifications,
        builder: (context, data, reload) {
          final items = listOf(data['data']);
          return RefreshableList(children: [
            if (items.isEmpty) const InlineEmpty(icon: Icons.notifications_none, message: "You're all caught up."),
            for (final n in items)
              Card(
                child: ListTile(
                  leading: Icon(n['read_at'] == null ? Icons.circle : Icons.circle_outlined, size: 12, color: Theme.of(context).colorScheme.primary, semanticLabel: n['read_at'] == null ? 'Unread' : 'Read'),
                  title: Text('${n['title']}', style: n['read_at'] == null ? const TextStyle(fontWeight: FontWeight.w600) : null),
                  subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    if ((n['message'] ?? '').toString().isNotEmpty) Text('${n['message']}', maxLines: 4, overflow: TextOverflow.ellipsis),
                    Text(relativeTime(n['created_at']), style: Theme.of(context).textTheme.bodySmall),
                  ]),
                  onTap: () async {
                    unawaited(WorkspaceApi.instance.markNotificationRead(intOf(n['id'])).catchError((_) {}));
                    final audiences = await ApiService.instance.audiences();
                    if (!context.mounted) return;
                    final place = placeForNotification('${n['type']} ${n['path'] ?? ''}', audiences);
                    if (place == WorkspacePlace.notifications) {
                      if (n['path'] != null) await openWebsite(context, '${n['path']}');
                    } else {
                      _openPlace(context, place);
                    }
                    await reload();
                  },
                ),
              ),
          ]);
        },
      ),
    );
  }

  void _openPlace(BuildContext context, WorkspacePlace place) {
    final Widget screen = switch (place) {
      WorkspacePlace.approvals => const LeaveApprovalsScreen(),
      WorkspacePlace.clearances => const ExitClearancesScreen(),
      WorkspacePlace.complaints => const ComplaintsScreen(),
      WorkspacePlace.signatures => const DocumentsToSignScreen(),
      WorkspacePlace.tasks => Scaffold(appBar: AppBar(title: Text(place.title)), body: const TasksScreen()),
      WorkspacePlace.leave => Scaffold(appBar: AppBar(title: Text(place.title)), body: const LeaveScreen()),
      WorkspacePlace.mentoring => Scaffold(appBar: AppBar(title: Text(place.title)), body: const MentoringScreen()),
      WorkspacePlace.jobs => Scaffold(appBar: AppBar(title: Text(place.title)), body: const EmployerJobsScreen()),
      WorkspacePlace.applicants => Scaffold(appBar: AppBar(title: Text(place.title)), body: const ApplicationsScreen()),
      _ => const SizedBox.shrink(),
    };
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen));
  }
}
