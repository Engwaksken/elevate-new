import 'package:elevateher360_participant/widgets/app_lock.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  late DateTime clock;
  late bool fingerprintOk;
  late bool enabled;

  setUp(() {
    clock = DateTime(2027);
    fingerprintOk = true;
    enabled = true;
  });

  AppLock create({required bool signedIn}) {
    final lock = AppLock(
      signedIn: signedIn,
      unlock: () async => fingerprintOk,
      shouldLock: () async => enabled,
      now: () => clock,
    );
    addTearDown(lock.dispose);
    return lock;
  }

  Widget app(AppLock lock, {VoidCallback? onUsePassword}) => MaterialApp(
        builder: (context, child) => AppLockCover(
          lock: lock,
          onUsePassword: onUsePassword ?? () {},
          child: child!,
        ),
        home: Builder(
          builder: (context) => TextButton(
            onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(
                builder: (_) => const Scaffold(body: TextField()))),
            child: const Text('Home'),
          ),
        ),
      );

  Future<void> leaveFor(WidgetTester tester, Duration time) async {
    for (final state in [AppLifecycleState.inactive, AppLifecycleState.hidden, AppLifecycleState.paused]) {
      tester.binding.handleAppLifecycleStateChanged(state);
    }
    clock = clock.add(time);
    for (final state in [AppLifecycleState.hidden, AppLifecycleState.inactive, AppLifecycleState.resumed]) {
      tester.binding.handleAppLifecycleStateChanged(state);
    }
    await tester.pumpAndSettle();
  }

  testWidgets('stays open when fingerprint sign-in is off', (tester) async {
    enabled = false;
    fingerprintOk = false;
    await tester.pumpWidget(app(create(signedIn: true)));
    await tester.pumpAndSettle();
    expect(find.text('Unlock ElevateHer360'), findsNothing);
  });

  testWidgets('asks at start and opens after a good fingerprint', (tester) async {
    fingerprintOk = false;
    var password = false;
    await tester.pumpWidget(app(create(signedIn: true), onUsePassword: () => password = true));
    await tester.pumpAndSettle();
    expect(find.text('Unlock ElevateHer360'), findsOneWidget);

    await tester.tap(find.text('Sign out and use password'));
    expect(password, isTrue);
    fingerprintOk = true;
    await tester.tap(find.text('Unlock'));
    await tester.pumpAndSettle();
    expect(find.text('Unlock ElevateHer360'), findsNothing);
  });

  testWidgets('covers inner screens, blocks back and keeps what was typed', (tester) async {
    await tester.pumpWidget(app(create(signedIn: false)));
    await tester.tap(find.text('Home'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'half a report');

    // Choosing a file takes a moment and does not lock.
    fingerprintOk = false;
    await leaveFor(tester, const Duration(seconds: 10));
    expect(find.text('Unlock ElevateHer360'), findsNothing);

    await leaveFor(tester, const Duration(minutes: 2));
    expect(find.text('Unlock ElevateHer360'), findsOneWidget);
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.text('Unlock ElevateHer360'), findsOneWidget);

    fingerprintOk = true;
    await tester.tap(find.text('Unlock'));
    await tester.pumpAndSettle();
    expect(find.text('half a report'), findsOneWidget);
  });
}
