import 'package:flutter/material.dart';

import 'screens/home_screen.dart';
import 'screens/verify_email_screen.dart';
import 'workspace/workspace_shell.dart';

/// The first screen after sign-in: the learning app for participants, the
/// workspace for staff, mentors and employers. The fingerprint lock covers
/// every screen from `MaterialApp.builder` (see `AppLock`).
Widget signedInHome({required bool workspace, bool emailVerified = true}) {
  if (workspace) return const WorkspaceShell();
  return emailVerified ? const HomeScreen() : const VerifyEmailScreen();
}
