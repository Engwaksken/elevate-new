import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:elevateher360_participant/services/api_service.dart';

/// Android restores backed-up app data onto a fresh install, but not the keys
/// that encrypted it, so reading the stored sign-in throws. The app must wipe
/// that data and carry on signed out instead of failing every request.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  const channel = MethodChannel('plugins.it_nomads.com/flutter_secure_storage');
  final calls = <String>[];
  var broken = true;
  final store = <String, String>{};

  setUp(() {
    calls.clear();
    store.clear();
    broken = true;
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(channel, (call) async {
      calls.add(call.method);
      final key = (call.arguments as Map?)?['key'] as String?;
      switch (call.method) {
        case 'read':
          if (broken) throw PlatformException(code: 'Exception encountered', message: 'javax.crypto.BadPaddingException: BAD_DECRYPT');
          return store[key];
        case 'write':
          if (broken) throw PlatformException(code: 'Exception encountered', message: 'BAD_DECRYPT');
          store[key!] = (call.arguments as Map)['value'] as String;
          return null;
        case 'deleteAll':
          broken = false; // clearing the unreadable data makes storage usable again
          store.clear();
          return null;
        case 'delete':
          store.remove(key);
          return null;
        default:
          return null;
      }
    });
  });

  tearDown(() => TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(channel, null));

  test('unreadable restored data is wiped and the app is simply signed out', () async {
    expect(await ApiService.instance.getToken(), isNull);
    expect(calls, contains('deleteAll'));
    expect(await ApiService.instance.currentUser(), isNull);
  });

  test('saving the sign-in clears unreadable data and retries', () async {
    await ApiService.instance.saveToken('abc123');
    expect(calls.where((c) => c == 'write').length, 2);
    expect(calls, contains('deleteAll'));
    expect(await ApiService.instance.getToken(), 'abc123');
  });
}
