import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:elevateher360_participant/screens/login_screen.dart';
import 'package:elevateher360_participant/services/api_service.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';

/// Answers every sign-in like the server does for an account with two-step sign-in.
class _Server implements HttpClientAdapter {
  _Server(this.step);

  final String step;
  final List<Map<String, dynamic>> logins = [];

  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    if (!options.path.endsWith('auth/login')) {
      return _json({'guides': []}, 200);
    }
    final body = Map<String, dynamic>.from(options.data as Map);
    logins.add(body);
    return body['code'] == null
        ? _json({'message': 'Enter the code.', 'code': step}, 422)
        : _json({'message': 'That code is wrong or has expired.', 'code': 'TWO_FACTOR_WRONG'}, 422);
  }

  ResponseBody _json(Map<String, dynamic> data, int status) =>
      ResponseBody.fromString(jsonEncode(data), status, headers: {
        Headers.contentTypeHeader: ['application/json'],
      });

  @override
  void close({bool force = false}) {}
}

void main() {
  Future<_Server> signIn(WidgetTester tester, String step) async {
    FlutterSecureStorage.setMockInitialValues({});
    final server = _Server(step);
    ApiService.instance.dio.httpClientAdapter = server;
    tester.view.physicalSize = const Size(500, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(const MaterialApp(home: LoginScreen()));
    await tester.enterText(find.byType(TextFormField).at(0), 'amina@example.org');
    await tester.enterText(find.byType(TextFormField).at(1), 'Secret-pass1');
    await tester.tap(find.text('Sign in'));
    await tester.pumpAndSettle();
    return server;
  }

  testWidgets('asks for the authenticator code and sends it', (tester) async {
    final server = await signIn(tester, 'TWO_FACTOR_APP');
    final box = find.byKey(const Key('two-step-code'));
    expect(box, findsOneWidget);
    expect(find.text('Enter the code.'), findsNothing);
    expect(find.text('Email me a new code'), findsNothing);

    await tester.enterText(box, '123456');
    await tester.tap(find.text('Sign in'));
    await tester.pumpAndSettle();
    expect(server.logins.last['code'], '123456');
    expect(server.logins.last['password'], 'Secret-pass1');
    expect(find.text('That code is wrong or has expired.'), findsOneWidget);
    expect(box, findsOneWidget);
  });

  testWidgets('can ask for a new email code or go back', (tester) async {
    final server = await signIn(tester, 'TWO_FACTOR_EMAIL');
    await tester.tap(find.text('Email me a new code'));
    await tester.pumpAndSettle();
    expect(server.logins.length, 2);
    expect(server.logins.last.containsKey('code'), isFalse);

    await tester.tap(find.text('Use another account'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('two-step-code')), findsNothing);
    expect(find.text('Forgot password?'), findsOneWidget);
  });
}
