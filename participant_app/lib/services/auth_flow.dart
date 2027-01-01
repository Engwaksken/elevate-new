import 'dart:async';

import '../core/logger.dart';
import 'api_service.dart';
import 'biometric_auth_service.dart';
import 'download_service.dart';
import 'goal_gate.dart';
import 'local_database.dart';
import 'notification_service.dart';
import 'sync_service.dart';

/// Sign-in / sign-out side effects shared by the login screen, the
/// sign-out action and the global 401 handler.
abstract final class AuthFlow {
  static Future<void> afterSignIn() async {
    // Not awaited: the notification permission prompt must not hold the
    // user on the login screen until they answer it.
    unawaited(
      NotificationService.instance.registerCurrentDevice().catchError(
            (Object error) => appLog('Device registration failed', error),
          ),
    );
    // Staff, mentors and employers load their workspace live; only
    // participants keep an offline copy.
    if (await ApiService.instance.isWorkspace()) return;

    // Not awaited either: the home screen opens straight away and fills in
    // as the first sync saves data (screens reload on dataVersion), instead
    // of holding the participant on the login screen for every request.
    unawaited(
      SyncService.instance.syncNow().catchError(
            // The app works from whatever is cached; sync retries later.
            (Object error) => appLog('Initial sync failed', error),
          ),
    );
  }

  /// Clears the server token (best effort) and all participant data held
  /// on this device, including offline files.
  static Future<void> signOut({bool remote = true}) async {
    GoalGate.reset();
    await SyncService.instance.stopAutoSync();
    await NotificationService.instance.unregisterDeviceToken();
    try {
      await NotificationService.instance.cancelTimetableReminders();
    } catch (error) {
      appLog('Unable to clear timetable reminders', error);
    }

    if (remote) {
      // The next person to sign in on a shared phone chooses for themselves.
      await BiometricAuthService.instance.disable();
      await ApiService.instance.logout();
    } else {
      await ApiService.instance.clearSession();
    }

    await LocalDatabase.instance.clearAll();
    await DownloadService.instance.removeAll();
  }
}
