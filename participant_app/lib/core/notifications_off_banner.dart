import 'dart:io';

import 'package:android_intent_plus/android_intent.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../services/notification_service.dart';
import 'logger.dart';
import 'theme/app_theme.dart';

/// Shown at the top of the home screen while the phone is blocking this app's
/// notifications, so reminders and messages can't pop up. "Turn on" asks
/// again and, if the phone won't ask, opens the app's notification settings.
/// Checked again each time the person comes back to the app.
class NotificationsOffBanner extends StatefulWidget {
  const NotificationsOffBanner({super.key});

  static const String androidPackage = 'org.elevateher360.app';

  @override
  State<NotificationsOffBanner> createState() => _NotificationsOffBannerState();
}

class _NotificationsOffBannerState extends State<NotificationsOffBanner>
    with WidgetsBindingObserver {
  bool _off = false;
  bool _dismissed = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _check();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _check();
  }

  Future<void> _check() async {
    final enabled = await NotificationService.instance.areNotificationsEnabled();
    if (mounted) setState(() => _off = !enabled);
  }

  Future<void> _turnOn() async {
    final enabled = await NotificationService.instance.askAgain();
    if (enabled) {
      if (mounted) setState(() => _off = false);
      return;
    }
    await _openSettings();
  }

  Future<void> _openSettings() async {
    try {
      if (Platform.isAndroid) {
        const intent = AndroidIntent(
          action: 'android.settings.APP_NOTIFICATION_SETTINGS',
          arguments: <String, dynamic>{
            'android.provider.extra.APP_PACKAGE':
                NotificationsOffBanner.androidPackage,
          },
        );
        await intent.launch();
        return;
      }
      await launchUrl(Uri.parse('app-settings:'));
    } catch (error) {
      appLog('Could not open notification settings', error);
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final show = _off && !_dismissed;

    return AnimatedSize(
      duration: const Duration(milliseconds: 200),
      child: !show
          ? const SizedBox(width: double.infinity)
          : Semantics(
              liveRegion: true,
              container: true,
              child: Material(
                color: scheme.primaryContainer,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(
                    AppSpacing.lg,
                    AppSpacing.xs,
                    AppSpacing.xs,
                    AppSpacing.xs,
                  ),
                  child: Row(
                    children: [
                      Icon(Icons.notifications_off_outlined,
                          color: scheme.onPrimaryContainer, size: 20),
                      const SizedBox(width: AppSpacing.sm),
                      Expanded(
                        child: Text(
                          'Notifications are off, so reminders and messages '
                          "won't pop up.",
                          style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                                color: scheme.onPrimaryContainer,
                                fontWeight: FontWeight.w600,
                              ),
                        ),
                      ),
                      TextButton(
                        style: TextButton.styleFrom(
                            foregroundColor: scheme.onPrimaryContainer),
                        onPressed: _turnOn,
                        child: const Text('Turn on'),
                      ),
                      IconButton(
                        tooltip: 'Not now',
                        color: scheme.onPrimaryContainer,
                        icon: const Icon(Icons.close, size: 18),
                        onPressed: () => setState(() => _dismissed = true),
                      ),
                    ],
                  ),
                ),
              ),
            ),
    );
  }
}
