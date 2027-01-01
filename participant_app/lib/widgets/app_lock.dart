import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../services/api_service.dart';
import '../services/biometric_auth_service.dart';

/// Locks the whole app behind the fingerprint when the person turned it on:
/// at start, and after the app was in the background for a while.
///
/// Create it before the [MaterialApp], so the back button reaches the lock
/// first and cannot close the page underneath.
class AppLock extends ChangeNotifier with WidgetsBindingObserver {
  AppLock({
    required bool signedIn,
    Future<bool> Function()? unlock,
    Future<bool> Function()? shouldLock,
    DateTime Function()? now,
  })  : _authenticate = unlock ?? BiometricAuthService.instance.authenticateIfEnabled,
        _shouldLock = shouldLock ?? _enabledAndSignedIn,
        _now = now ?? DateTime.now {
    WidgetsBinding.instance.addObserver(this);
    if (signedIn) {
      _locked = true;
      open();
    }
  }

  /// Picking a file or taking a photo also leaves the app for a moment.
  static const grace = Duration(seconds: 30);

  final Future<bool> Function() _authenticate;
  final Future<bool> Function() _shouldLock;
  final DateTime Function() _now;

  bool _locked = false;
  bool _busy = false;
  bool _failed = false;
  bool _disposed = false;
  DateTime? _leftAt;

  bool get locked => _locked;
  bool get busy => _busy;
  bool get failed => _failed;

  static Future<bool> _enabledAndSignedIn() async =>
      await BiometricAuthService.instance.isEnabled &&
      await ApiService.instance.hasToken();

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    // The fingerprint prompt itself also pauses the app.
    if (_busy) return;
    if (state == AppLifecycleState.paused) {
      _leftAt ??= _now();
    } else if (state == AppLifecycleState.resumed) {
      final left = _leftAt;
      _leftAt = null;
      if (!_locked && left != null && _now().difference(left) >= grace) {
        // Covered at once, before looking up whether the lock is on.
        _locked = true;
        open();
      }
    }
  }

  @override
  Future<bool> didPopRoute() async => _locked;

  Future<void> open() async {
    if (_busy) return;
    _busy = true;
    _failed = false;
    _changed();
    final opened = !await _shouldLock() || await _authenticate();
    _busy = false;
    _leftAt = null;
    _locked = !opened;
    _failed = !opened;
    _changed();
  }

  /// After signing out: there is nothing left to protect.
  void release() {
    _locked = false;
    _failed = false;
    _changed();
  }

  void _changed() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }
}

/// Draws the lock over every page (used in `MaterialApp.builder`). The pages
/// stay as they were underneath, so nothing typed is lost.
class AppLockCover extends StatelessWidget {
  const AppLockCover({
    super.key,
    required this.lock,
    required this.onUsePassword,
    required this.child,
  });

  final AppLock lock;
  final VoidCallback onUsePassword;
  final Widget child;

  @override
  Widget build(BuildContext context) => ListenableBuilder(
        listenable: lock,
        child: child,
        builder: (context, child) => Stack(
          fit: StackFit.expand,
          children: [
            ExcludeFocus(
              excluding: lock.locked,
              child: ExcludeSemantics(excluding: lock.locked, child: child),
            ),
            if (lock.locked) _LockScreen(lock: lock, onUsePassword: onUsePassword),
          ],
        ),
      );
}

class _LockScreen extends StatelessWidget {
  const _LockScreen({required this.lock, required this.onUsePassword});

  final AppLock lock;
  final VoidCallback onUsePassword;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpacing.xl),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 380),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.fingerprint, size: 72, color: theme.colorScheme.primary),
                  const SizedBox(height: AppSpacing.lg),
                  Text('Unlock ElevateHer360',
                      style: theme.textTheme.headlineSmall, textAlign: TextAlign.center),
                  const SizedBox(height: AppSpacing.sm),
                  Text(
                    lock.failed
                        ? 'That did not work. Try again, or sign in with your password.'
                        : 'Use your fingerprint or face to continue.',
                    textAlign: TextAlign.center,
                  ),
                  const SizedBox(height: AppSpacing.lg),
                  FilledButton.icon(
                    onPressed: lock.busy ? null : lock.open,
                    icon: const Icon(Icons.fingerprint),
                    label: Text(lock.busy ? 'Waiting…' : 'Unlock'),
                  ),
                  TextButton(
                    onPressed: lock.busy ? null : onUsePassword,
                    child: const Text('Sign out and use password'),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
