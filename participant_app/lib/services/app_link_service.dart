import 'dart:async';

import 'package:app_links/app_links.dart';
import 'package:flutter/foundation.dart';

import '../core/logger.dart';

/// What a website link points at, for opening the matching screen.
enum AppLinkKind { course, courses, job, jobs, event, events, library, home }

@immutable
class AppLinkTarget {
  const AppLinkTarget(this.kind, [this.id]);

  final AppLinkKind kind;
  final int? id;

  @override
  bool operator ==(Object other) => other is AppLinkTarget && other.kind == kind && other.id == id;

  @override
  int get hashCode => Object.hash(kind, id);

  @override
  String toString() => 'AppLinkTarget($kind, $id)';
}

/// Opens links to the ElevateHer360 website (Android App Links) in the app:
/// courses, jobs and events go to the matching screen.
///
/// The home screen [attach]es once signed in; a link that arrives earlier
/// (e.g. the one that launched the app before sign-in) waits until then.
class AppLinkService {
  AppLinkService._();

  static final AppLinkService instance = AppLinkService._();

  /// Hosts whose links the app claims (see AndroidManifest.xml).
  static const hosts = {'site.elevateher360.org'};

  final AppLinks _appLinks = AppLinks();
  StreamSubscription<Uri>? _subscription;
  void Function(AppLinkTarget)? _handler;
  AppLinkTarget? _pending;
  bool _started = false;
  Uri? _lastUri;
  DateTime? _lastAt;

  /// Starts listening (once) and delivers links to [handler] from now on,
  /// including one that arrived before.
  void attach(void Function(AppLinkTarget) handler) {
    _handler = handler;
    final pending = _pending;
    _pending = null;
    if (pending != null) handler(pending);
    _start();
  }

  void detach(void Function(AppLinkTarget) handler) {
    if (identical(_handler, handler)) _handler = null;
  }

  /// Begins listening without a screen yet (links are kept until [attach]).
  void start() => _start();

  void _start() {
    if (_started) return;
    _started = true;
    try {
      _subscription = _appLinks.uriLinkStream.listen(_receive, onError: (Object error) {
        appLog('App link stream error', error);
      });
      unawaited(_appLinks
          .getInitialLink()
          .timeout(const Duration(seconds: 3), onTimeout: () => null)
          .then((uri) {
        if (uri != null) _receive(uri);
      }).catchError((Object error) {
        appLog('Initial app link unavailable', error);
      }));
    } catch (error) {
      // Links simply open the home screen if this fails.
      appLog('App links unavailable', error);
    }
  }

  void _receive(Uri uri) {
    // The launch link can arrive both from getInitialLink and the stream.
    final now = DateTime.now();
    if (uri == _lastUri && _lastAt != null && now.difference(_lastAt!) < const Duration(seconds: 5)) return;
    _lastUri = uri;
    _lastAt = now;

    final target = parse(uri);
    if (target == null) return;
    final handler = _handler;
    if (handler != null) {
      handler(target);
    } else {
      _pending = target;
    }
  }

  /// Maps a website address to a screen, or null for links the app doesn't handle.
  static AppLinkTarget? parse(Uri uri) {
    if (!(uri.scheme == 'https' || uri.scheme == 'http') || !hosts.contains(uri.host.toLowerCase())) {
      return null;
    }
    final parts = uri.pathSegments.where((s) => s.isNotEmpty).toList();
    int? idAt(int i) => parts.length > i ? int.tryParse(parts[i]) : null;

    if (parts.isEmpty || parts.first == 'app') return const AppLinkTarget(AppLinkKind.home);
    switch (parts.first) {
      case 'learning':
        // /learning and /learning/courses/{id}
        if (parts.length >= 3 && parts[1] == 'courses' && idAt(2) != null) {
          return AppLinkTarget(AppLinkKind.course, idAt(2));
        }
        return const AppLinkTarget(AppLinkKind.courses);
      case 'jobs':
        final id = idAt(1);
        return id != null ? AppLinkTarget(AppLinkKind.job, id) : const AppLinkTarget(AppLinkKind.jobs);
      case 'events':
        final id = idAt(1);
        return id != null ? AppLinkTarget(AppLinkKind.event, id) : const AppLinkTarget(AppLinkKind.events);
      case 'library':
        return const AppLinkTarget(AppLinkKind.library);
    }
    return null;
  }

  @visibleForTesting
  Future<void> dispose() async {
    await _subscription?.cancel();
    _subscription = null;
    _started = false;
  }
}
