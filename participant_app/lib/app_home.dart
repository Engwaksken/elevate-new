import 'package:flutter/material.dart';

import 'screens/home_screen.dart';
import 'screens/login_screen.dart';
import 'screens/verify_email_screen.dart';
import 'widgets/biometric_gate.dart';
import 'workspace/workspace_shell.dart';

/// The first screen after sign-in: the learning app for participants, the
/// workspace for staff, mentors and employers.
Widget signedInHome({required bool workspace, bool emailVerified = true}) {
  if (workspace) {
    return BiometricGate(
      child: const WorkspaceShell(),
      loginBuilder: (_) => const LoginScreen(),
    );
  }

  return emailVerified
      ? BiometricGate(
          child: const HomeScreen(),
          loginBuilder: (_) => const LoginScreen(),
        )
      : const VerifyEmailScreen();
}
