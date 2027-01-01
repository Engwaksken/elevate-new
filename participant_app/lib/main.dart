import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'core/app_config.dart';
import 'core/logger.dart';
import 'core/session_events.dart';
import 'app_home.dart';
import 'core/theme/app_theme.dart';
import 'screens/login_screen.dart';
import 'services/api_service.dart';
import 'services/auth_flow.dart';
import 'services/notification_service.dart';
import 'widgets/app_lock.dart';

final GlobalKey<NavigatorState> appNavigatorKey = GlobalKey<NavigatorState>();

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  // Bundled Rubik font (SIL Open Font License 1.1), shown on the
  // open-source licences page.
  LicenseRegistry.addLicense(() async* {
    final text = await rootBundle.loadString('assets/fonts/Rubik-OFL.txt');
    yield LicenseEntryWithLineBreaks(const ['Rubik font'], text);
  });

  // Draw a frame straight away. Startup work runs behind a loading screen:
  // awaiting it before runApp left a blank white screen whenever a platform
  // call (Firebase via Play services, the keystore) was slow to answer.
  runApp(const AppStartup());
}

/// What the app needs to know before choosing its first screen.
class StartupState {
  const StartupState({required this.signedIn, this.emailVerified = true, this.workspace = false});

  final bool signedIn;
  final bool emailVerified;

  /// Staff, mentor or employer account (the workspace, not the learning app).
  final bool workspace;
}

/// Prepares notifications and reads the saved session. Every step has a
/// time limit, so a platform call that never answers can't keep the app on
/// the loading screen: notifications set up late (or not at all), and an
/// unreadable session falls back to the sign-in screen.
Future<StartupState> bootstrap() async {
  try {
    await NotificationService.instance
        .initialise()
        .timeout(const Duration(seconds: 6));
  } catch (error, stackTrace) {
    // A timeout leaves initialise() finishing in the background.
    appLog('Notification setup slow or failed; continuing', error, stackTrace);
  }

  var signedIn = false;
  var emailVerified = true;
  var workspace = false;
  try {
    signedIn = await ApiService.instance
        .hasToken()
        .timeout(const Duration(seconds: 5));
    if (signedIn) {
      workspace = await ApiService.instance
          .isWorkspace()
          .timeout(const Duration(seconds: 5), onTimeout: () => false);
      // Only an explicit false from the server gates the app, so an existing
      // session whose cache predates the flag is never locked out.
      emailVerified = await ApiService.instance
          .emailVerified()
          .timeout(const Duration(seconds: 5), onTimeout: () => true);
    }
  } catch (error, stackTrace) {
    appLog('Saved session unreadable; showing sign-in', error, stackTrace);
    signedIn = false;
  }

  if (signedIn) {
    unawaited(NotificationService.instance.registerCurrentDevice());
  }
  return StartupState(signedIn: signedIn, emailVerified: emailVerified, workspace: workspace);
}

/// Shows a loading screen while [bootstrap] runs, then the app.
class AppStartup extends StatefulWidget {
  const AppStartup({super.key, this.start = bootstrap});

  final Future<StartupState> Function() start;

  @override
  State<AppStartup> createState() => _AppStartupState();
}

class _AppStartupState extends State<AppStartup> {
  late final Future<StartupState> _state = widget.start();

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<StartupState>(
      future: _state,
      builder: (context, snapshot) {
        final state = snapshot.data;
        if (state != null) {
          return ElevateHer360App(
            signedIn: state.signedIn,
            emailVerified: state.emailVerified,
            workspace: state.workspace,
          );
        }
        if (snapshot.hasError) {
          // bootstrap() catches its own failures; this is a last resort.
          return const ElevateHer360App(signedIn: false);
        }
        return MaterialApp(
          debugShowCheckedModeBanner: false,
          title: AppConfig.appName,
          theme: AppTheme.light(),
          darkTheme: AppTheme.dark(),
          themeMode: ThemeMode.system,
          home: const _LoadingScreen(),
        );
      },
    );
  }
}

class _LoadingScreen extends StatelessWidget {
  const _LoadingScreen();

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: Semantics(
          liveRegion: true,
          label: 'Opening ${AppConfig.appName}',
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Image.asset('assets/logo.png', width: 96, height: 96),
              const SizedBox(height: AppSpacing.lg),
              const SizedBox(
                width: 28,
                height: 28,
                child: CircularProgressIndicator(strokeWidth: 3),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class ElevateHer360App extends StatefulWidget {
  const ElevateHer360App({
    super.key,
    required this.signedIn,
    this.emailVerified = true,
    this.workspace = false,
  });

  final bool signedIn;
  final bool emailVerified;
  final bool workspace;

  @override
  State<ElevateHer360App> createState() => _ElevateHer360AppState();
}

class _ElevateHer360AppState extends State<ElevateHer360App> {
  StreamSubscription<String>? _sessionSub;
  late final AppLock _lock;

  @override
  void initState() {
    super.initState();
    _lock = AppLock(signedIn: widget.signedIn);
    _sessionSub = SessionEvents.instance.sessionExpired.listen(_onExpired);
  }

  @override
  void dispose() {
    _sessionSub?.cancel();
    _lock.dispose();
    super.dispose();
  }

  /// A 401 from the API: the token was revoked or expired. Clear local
  /// data and return to sign-in with an explanation.
  Future<void> _onExpired(String message) async {
    await AuthFlow.signOut(remote: false);

    appNavigatorKey.currentState?.pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => LoginScreen(notice: message)),
      (_) => false,
    );
  }

  /// The fingerprint did not work: sign out and start again with a password.
  Future<void> _usePassword() async {
    await AuthFlow.signOut();
    appNavigatorKey.currentState?.pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => const LoginScreen()),
      (_) => false,
    );
    _lock.release();
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      builder: (context, child) => AppLockCover(
        lock: _lock,
        onUsePassword: _usePassword,
        child: child ?? const SizedBox.shrink(),
      ),
      navigatorKey: appNavigatorKey,
      debugShowCheckedModeBanner: false,
      title: AppConfig.appName,
      theme: AppTheme.light(),
      darkTheme: AppTheme.dark(),
      themeMode: ThemeMode.system,
      home: widget.signedIn
          ? signedInHome(workspace: widget.workspace, emailVerified: widget.emailVerified)
          : const LoginScreen(),
    );
  }
}
