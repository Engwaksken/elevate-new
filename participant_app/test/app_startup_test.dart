import 'dart:async';

import 'package:elevateher360_participant/main.dart';
import 'package:elevateher360_participant/screens/login_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('draws a loading screen at once while startup is pending',
      (tester) async {
    final startup = Completer<StartupState>();
    await tester.pumpWidget(AppStartup(start: () => startup.future));

    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    expect(find.byType(LoginScreen), findsNothing);

    startup.complete(const StartupState(signedIn: false));
    await tester.pumpAndSettle();

    expect(find.byType(LoginScreen), findsOneWidget);
  });

  testWidgets('falls back to sign-in if startup fails', (tester) async {
    await tester.pumpWidget(
        AppStartup(start: () => Future.error(StateError('keystore'))));
    await tester.pumpAndSettle();

    expect(find.byType(LoginScreen), findsOneWidget);
  });
}
