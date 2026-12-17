import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/theme/app_theme.dart';
import '../services/api_service.dart';
import 'feedback.dart';

/// Guide links an administrator added for the sign-in pages. The app has one
/// sign-in for everyone, so they are grouped by who they are for. Shows
/// nothing while loading, offline or when there are none.
class LoginGuides extends StatefulWidget {
  const LoginGuides({super.key, this.load});

  /// Replaced in tests.
  final Future<List<Map<String, dynamic>>> Function()? load;

  @override
  State<LoginGuides> createState() => _LoginGuidesState();
}

class _LoginGuidesState extends State<LoginGuides> {
  List<Map<String, dynamic>> _groups = const [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final groups = await (widget.load ?? ApiService.instance.loginGuides)();
      if (mounted) setState(() => _groups = groups);
    } catch (_) {
      // Signing in works without the guides.
    }
  }

  Future<void> _open(String url) async {
    final uri = Uri.tryParse(url);
    var opened = false;
    try {
      opened = uri != null &&
          (uri.isScheme('https') || uri.isScheme('http')) &&
          await launchUrl(uri, mode: LaunchMode.externalApplication);
    } catch (_) {
      // Reported below.
    }
    if (!opened && mounted) showAppSnackBar(context, "We couldn't open this guide.", error: true);
  }

  @override
  Widget build(BuildContext context) {
    if (_groups.isEmpty) return const SizedBox.shrink();
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.xl),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Semantics(header: true, child: Text('Need help? Read the guides', style: theme.textTheme.titleSmall)),
        for (final group in _groups)
          ExpansionTile(
            tilePadding: EdgeInsets.zero,
            shape: const Border(),
            leading: Icon(
              switch (group['audience']) {
                'mentor' => Icons.diversity_3_outlined,
                'employer' => Icons.work_outline,
                'staff' => Icons.badge_outlined,
                _ => Icons.school_outlined,
              },
              color: theme.colorScheme.primary,
            ),
            title: Text('${group['label']} guides'),
            children: [
              for (final link in (group['links'] as List? ?? const []).whereType<Map>())
                ListTile(
                  contentPadding: const EdgeInsets.only(left: AppSpacing.sm),
                  leading: const Icon(Icons.menu_book_outlined),
                  title: Text('${link['title']}'),
                  trailing: const Icon(Icons.open_in_new, size: 18),
                  onTap: () => _open('${link['url']}'),
                ),
            ],
          ),
      ]),
    );
  }
}
