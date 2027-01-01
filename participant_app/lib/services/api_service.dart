import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../core/app_config.dart';
import '../core/logger.dart';
import '../core/network/app_exception.dart';
import '../core/session_events.dart';

/// A file held in memory by the in-app viewer.
class FileBytes {
  const FileBytes(this.bytes, {this.contentType});

  final Uint8List bytes;
  final String? contentType;
}

/// Single HTTP client for the participant API
/// (base: https://site.elevateher360.org/api/v1/participant).
///
/// Every public method throws [AppException] on failure, never a raw
/// [DioException], so UI code can show `error.message` safely.
class ApiService {
  ApiService._();

  static final ApiService instance = ApiService._();

  static const String _tokenKey = 'auth_token';
  static const String _currentUserKey = 'current_user';

  final FlutterSecureStorage _secure = const FlutterSecureStorage();

  late final Uri _apiUri = Uri.parse(AppConfig.apiBaseUrl);

  /// Sibling API prefix for IT support, which lives under `/api/v1` (not the
  /// participant prefix). e.g. https://site.../api/v1/it-support.
  Uri get _itSupportUri {
    final segments = _apiUri.pathSegments.toList();
    if (segments.isNotEmpty) segments.removeLast(); // drop "participant"
    segments.add('it-support');
    return _apiUri.replace(pathSegments: segments);
  }

  /// Full URL for a path under the IT support prefix (used so dio's base
  /// participant URL is ignored for these sibling routes).
  String _itSupport(String path) => '$_itSupportUri/$path';

  /// The API root shared by every kind of account (`/api/v1`), e.g. for the
  /// common sign-in and the staff / mentor / employer workspace.
  Uri get _rootUri {
    final segments = _apiUri.pathSegments.toList();
    if (segments.isNotEmpty) segments.removeLast(); // drop "participant"
    return _apiUri.replace(pathSegments: segments);
  }

  /// Full URL for a path under `/api/v1`.
  String rootUrl(String path) => '$_rootUri/$path';

  late final Dio dio = Dio(
    BaseOptions(
      baseUrl: AppConfig.apiBaseUrl,
      connectTimeout: const Duration(seconds: 20),
      receiveTimeout: const Duration(seconds: 45),
      sendTimeout: const Duration(seconds: 45),
      headers: const {'Accept': 'application/json'},
      responseType: ResponseType.json,
    ),
  )..interceptors.add(
      InterceptorsWrapper(
        onRequest: _onRequest,
        onError: _onError,
      ),
    );

  Future<void> _onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    // Only send the bearer token to our own API host, never to third-party
    // file hosts or CDNs that a lesson URL may point at.
    if (options.uri.host == _apiUri.host) {
      final token = await getToken();
      if (token != null) {
        options.headers['Authorization'] = 'Bearer $token';
      }
    } else {
      options.headers.remove('Authorization');
    }

    handler.next(options);
  }

  Future<void> _onError(
    DioException error,
    ErrorInterceptorHandler handler,
  ) async {
    final mapped = AppException.fromDio(error);

    appLog(
      'HTTP ${error.requestOptions.method} ${error.requestOptions.uri.path} '
      'failed (${error.response?.statusCode ?? error.type.name})',
    );

    final isLogin = error.requestOptions.path.endsWith('/login');
    final isOwnHost = error.requestOptions.uri.host == _apiUri.host;

    if (mapped.kind == AppErrorKind.unauthorised && !isLogin && isOwnHost) {
      if (await hasToken()) {
        await clearSession();
        SessionEvents.instance.notifyExpired(mapped.message);
      }
    }

    handler.next(error.copyWith(error: mapped, message: mapped.message));
  }

  /// Runs [call] and converts any failure into an [AppException].
  Future<T> _guard<T>(Future<T> Function() call) async {
    try {
      return await call();
    } on AppException {
      rethrow;
    } catch (error, stack) {
      if (error is! DioException) {
        appLog('Unexpected API error', error, stack);
      }
      throw AppException.from(error);
    }
  }

  Future<Map<String, dynamic>> _getMap(
    String path, {
    Map<String, dynamic>? query,
  }) =>
      _guard(() async {
        final response = await dio.get(path, queryParameters: query);
        return _mapResponse(response.data);
      });

  // =========================================================
  // TOKEN / SESSION
  // =========================================================

  /// Reads a stored value. Data Android restored from a backup onto a new
  /// install cannot be decrypted (the keys are not backed up), so every read
  /// would fail and the app could never reach the server. Unreadable data is
  /// wiped instead: the person simply signs in again.
  Future<String?> _read(String key) async {
    try {
      return await _secure.read(key: key);
    } catch (error) {
      appLog('Stored sign-in data is unreadable; clearing it', error);
      await _wipeStorage();
      return null;
    }
  }

  /// Writes a stored value, clearing unreadable old data and retrying once.
  Future<void> _write(String key, String value) async {
    try {
      await _secure.write(key: key, value: value);
    } catch (error) {
      appLog('Could not save sign-in data; clearing old data and retrying', error);
      await _wipeStorage();
      await _secure.write(key: key, value: value);
    }
  }

  Future<void> _wipeStorage() async {
    try {
      await _secure.deleteAll();
    } catch (error) {
      appLog('Could not clear stored data', error);
    }
  }

  Future<String?> getToken() async {
    final token = (await _read(_tokenKey))?.trim();
    return token == null || token.isEmpty ? null : token;
  }

  Future<void> saveToken(String token) async {
    final cleaned = token.trim();
    if (cleaned.isEmpty) return;
    await _write(_tokenKey, cleaned);
  }

  Future<bool> hasToken() async => await getToken() != null;

  // =========================================================
  // AUTHENTICATION
  // =========================================================

  /// POST /api/v1/participant/login (outside the auth group).
  Future<Map<String, dynamic>> login({
    required String email,
    required String password,
    String? code,
  }) =>
      _guard(() async {
        // One sign-in for participants, staff, mentors and employers.
        final response = await dio.post(
          rootUrl('auth/login'),
          data: {
            'email': email.trim().toLowerCase(),
            'password': password,
            // Second step: from the authenticator app, an email or a recovery code.
            if (code != null && code.trim().isNotEmpty) 'code': code.trim(),
            'device_name': 'ElevateHer360 ${Platform.operatingSystem}',
          },
        );

        final data = _mapResponse(response.data);
        final token = data['token']?.toString();

        if (token == null || token.trim().isEmpty) {
          throw const AppException(
            AppErrorKind.unknown,
            "We couldn't sign you in. Please try again.",
          );
        }

        await saveToken(token);

        final user = data['user'];
        if (user is Map) {
          await saveCurrentUser({
            ...Map<String, dynamic>.from(user),
            'audience': data['audience'] ?? user['audience'] ?? 'participant',
            'audiences': data['audiences'] ?? user['audiences'] ?? const ['participant'],
          });
        }

        return data;
      });

  Future<void> logout() async {
    try {
      if (await hasToken()) {
        await dio.post(rootUrl('auth/logout'));
      }
    } catch (_) {
      // Logout must still clear the local session when offline.
    } finally {
      await clearSession();
    }
  }

  Future<void> clearSession() async {
    try {
      await _secure.delete(key: _tokenKey);
      await _secure.delete(key: _currentUserKey);
    } catch (_) {
      await _wipeStorage();
    }
  }

  Future<Map<String, dynamic>?> currentUser() async {
    final raw = await _read(_currentUserKey);
    if (raw == null || raw.trim().isEmpty) return null;

    try {
      final decoded = jsonDecode(raw);
      if (decoded is Map) return Map<String, dynamic>.from(decoded);
    } catch (_) {
      await _wipeStorage();
    }
    return null;
  }

  Future<void> saveCurrentUser(Map<String, dynamic> user) async {
    await _write(_currentUserKey, jsonEncode(user));
  }

  /// What the signed-in account uses: `participant`, or `staff`, `mentor`
  /// or `employer` (the workspace). Sessions saved before this existed were
  /// all participants.
  Future<String> audience() async {
    final user = await currentUser();
    return user?['audience']?.toString() ?? 'participant';
  }

  /// Every workspace audience of the account (a staff member can also mentor).
  Future<List<String>> audiences() async {
    final user = await currentUser();
    final list = user?['audiences'];
    if (list is List && list.isNotEmpty) return list.map((e) => e.toString()).toList();
    return [await audience()];
  }

  Future<bool> isWorkspace() async => await audience() != 'participant';

  // =========================================================
  // PARTICIPANT
  // =========================================================

  Future<Map<String, dynamic>> me() async {
    final data = await _getMap('/me');
    final user = data['user'];
    if (user is Map) {
      await saveCurrentUser(Map<String, dynamic>.from(user));
    }
    return data;
  }

  Future<Map<String, dynamic>> dashboard() => _getMap('/dashboard');

  /// Whether the signed-in participant's email is verified, from the stored
  /// user. Returns true when the flag is absent so existing sessions are not
  /// locked out before their next refresh.
  Future<bool> emailVerified() async {
    final user = await currentUser();
    return user?['email_verified'] != false;
  }

  /// POST /email/verification-notification - resend the verification email.
  Future<Map<String, dynamic>> resendVerificationEmail() => _guard(() async {
        final response = await dio.post('/email/verification-notification');
        return _mapResponse(response.data);
      });

  // =========================================================
  // PROFILE
  // =========================================================

  /// GET /profile -> `{profile: {...}, editable_fields: [...]}`.
  Future<Map<String, dynamic>> profile() => _getMap('/profile');

  /// PUT /profile with the editable fields. 422 carries `errors`.
  Future<Map<String, dynamic>> updateProfile(Map<String, dynamic> fields) =>
      _guard(() async {
        final response = await dio.put('/profile', data: fields);
        return _mapResponse(response.data);
      });

  /// POST /profile/photo (multipart `photo`, jpg/png/webp, 5 MB max).
  Future<Map<String, dynamic>> uploadProfilePhoto(String localPath) =>
      _guard(() async {
        final file = File(localPath);
        final form = FormData.fromMap({
          'photo': await MultipartFile.fromFile(
            file.path,
            filename: file.uri.pathSegments.last,
          ),
        });
        final response = await dio.post(
          '/profile/photo',
          data: form,
          options: Options(contentType: 'multipart/form-data'),
        );
        return _mapResponse(response.data);
      });

  /// DELETE /profile/photo.
  Future<Map<String, dynamic>> deleteProfilePhoto() => _guard(() async {
        final response = await dio.delete('/profile/photo');
        return _mapResponse(response.data);
      });

  /// GET /profile/photo (authenticated image stream) saved to [savePath].
  Future<void> downloadProfilePhoto(String savePath) => _guard(() async {
        await dio.download(
          '/profile/photo',
          savePath,
          options: Options(headers: {'Accept': 'image/*'}),
        );
      });

  /// PUT /profile/password. 422 (e.g. wrong current password) has `errors`.
  Future<Map<String, dynamic>> changePassword({
    required String currentPassword,
    required String password,
    required String confirmation,
  }) =>
      _guard(() async {
        final response = await dio.put(
            await isWorkspace() ? rootUrl('workspace/password') : '/profile/password',
            data: {
          'current_password': currentPassword,
          'password': password,
          'password_confirmation': confirmation,
        });
        return _mapResponse(response.data);
      });

  // =========================================================
  // ACCOUNT DELETION
  // =========================================================

  /// GET /account/deletion-request -> `{request: {...}|null, days_to_process}`.
  Future<Map<String, dynamic>> accountDeletionRequest() =>
      _getMap('/account/deletion-request');

  /// POST /account/deletion-request. An admin completes it within
  /// `days_to_process` days. 422 (wrong password) carries `errors`.
  Future<Map<String, dynamic>> requestAccountDeletion({
    required String password,
    String? reason,
  }) =>
      _guard(() async {
        final response = await dio.post('/account/deletion-request', data: {
          'password': password,
          if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
        });
        return _mapResponse(response.data);
      });

  // =========================================================
  // PROGRESS
  // =========================================================

  /// GET /progress -> `{summary, courses, recent_activity}`.
  Future<Map<String, dynamic>> progress() => _getMap('/progress');

  /// Help & Support contacts managed in Admin > Support Settings.
  Future<Map<String, dynamic>> support() => _getMap('/support');

  // =========================================================
  // IT SUPPORT
  // =========================================================

  /// GET /api/v1/it-support/tickets -> paginated `{data, links, meta}`.
  Future<Map<String, dynamic>> itSupportTickets({int page = 1}) =>
      _getMap(_itSupport('tickets'), query: {'page': page});

  /// GET /api/v1/it-support/tickets/{id} -> `{data: {...ticket...}}`.
  Future<Map<String, dynamic>> itSupportTicket(int id) =>
      _getMap(_itSupport('tickets/$id'));

  /// POST /api/v1/it-support/tickets -> 201 `{data: {...ticket...}}`.
  Future<Map<String, dynamic>> createItSupportTicket({
    required String subject,
    required String description,
    String? category,
    String? priority,
  }) =>
      _guard(() async {
        final response = await dio.post(
          _itSupport('tickets'),
          data: {
            'subject': subject.trim(),
            'description': description.trim(),
            if (category != null && category.trim().isNotEmpty)
              'category': category.trim(),
            if (priority != null && priority.trim().isNotEmpty)
              'priority': priority.trim(),
          },
        );
        return _mapResponse(response.data);
      });

  // =========================================================
  // SYNCHRONISATION
  // =========================================================

  /// GET /sync?last_synced_at=... (omit for a full sync).
  Future<Map<String, dynamic>> sync({String? lastSyncedAt}) {
    final since = lastSyncedAt?.trim() ?? '';
    return _getMap(
      '/sync',
      query: since.isEmpty ? null : {'last_synced_at': since},
    );
  }

  /// POST /offline-actions. The backend expects
  /// `{operations: [{client_operation_id, type, payload}]}` and returns
  /// `{results: [{client_operation_id, status}]}`.
  Future<Map<String, dynamic>> postOfflineActions(
    List<Map<String, dynamic>> operations,
  ) async {
    if (operations.isEmpty) return {'results': <dynamic>[]};

    return _guard(() async {
      final response = await dio.post(
        '/offline-actions',
        data: {'operations': operations},
      );
      return _mapResponse(response.data);
    });
  }

  // =========================================================
  // COURSES AND LESSONS
  // =========================================================

  Future<Map<String, dynamic>> courses({int page = 1, String? search}) =>
      _getMap('/courses', query: {
        'page': page,
        if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
      });

  Future<Map<String, dynamic>> course(int id) => _getMap('/courses/$id');

  // =========================================================
  // DIGITAL LIBRARY
  // =========================================================

  /// GET /library -> `{data, current_page, last_page, categories}`.
  Future<Map<String, dynamic>> library({int page = 1, String? search, int? categoryId}) =>
      _getMap('/library', query: {
        'page': page,
        if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
        if (categoryId != null) 'category': categoryId,
      });

  /// GET /library/mine -> `{continue, bookmarks}`.
  Future<Map<String, dynamic>> libraryMine() => _getMap('/library/mine');

  Future<Map<String, dynamic>> libraryBook(int id) => _getMap('/library/$id');

  /// The book's PDF for the in-app reader. The server sends it base64-encoded
  /// as text (like the website reader), which some antivirus apps leave alone.
  Future<Uint8List> libraryBookPdf(int id, {CancelToken? cancelToken}) =>
      _guard(() async {
        final response = await dio.get<String>(
          '/library/$id/file',
          cancelToken: cancelToken,
          options: Options(
            responseType: ResponseType.plain,
            headers: {'Accept': 'text/plain'},
            receiveTimeout: const Duration(minutes: 3),
          ),
        );
        return base64Decode((response.data ?? '').trim());
      });

  Future<Uint8List> libraryCover(String path) => _guard(() async {
        final response = await dio.get<List<int>>(
          path,
          options: Options(responseType: ResponseType.bytes, headers: {'Accept': 'image/*'}),
        );
        final data = response.data ?? const <int>[];
        return data is Uint8List ? data : Uint8List.fromList(data);
      });

  Future<Map<String, dynamic>> saveLibraryProgress(int id, {required int page, required int totalPages}) =>
      _guard(() async {
        final response = await dio.post('/library/$id/progress', data: {'page': page, 'total_pages': totalPages});
        return _mapResponse(response.data);
      });

  /// Adds or removes a bookmark; returns whether the book is now bookmarked.
  Future<bool> toggleLibraryBookmark(int id) => _guard(() async {
        final response = await dio.post('/library/$id/bookmark');
        return _mapResponse(response.data)['bookmarked'] == true;
      });

  /// Asks the library team for permission to save a copy. Returns the server's message.
  Future<String> requestLibraryDownload(int id, {String? reason}) => _guard(() async {
        final response = await dio.post('/library/$id/request-download', data: {
          if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
        });
        return _mapResponse(response.data)['message']?.toString() ?? 'Request sent.';
      });

  /// GET /lessons/{id} -> `{"lesson": {...}}`. Also records "opened" on
  /// the server. Returns 403 for locked modules.
  Future<Map<String, dynamic>> lesson(int id) async {
    final data = await _getMap('/lessons/$id');
    for (final key in ['lesson', 'data']) {
      final inner = data[key];
      if (inner is Map) return Map<String, dynamic>.from(inner);
    }
    return data;
  }

  /// Streams an authenticated API file (lesson file, extra lesson file or
  /// assignment attachment) to [savePath].
  ///
  /// [path] is a `download_path` relative to the participant base
  /// (e.g. `/lessons/1/download`) or an absolute URL on the API host.
  /// Public `/storage/...` URLs are deliberately not supported: they are
  /// unauthenticated and were the source of broken (404) downloads.
  Future<Response<dynamic>> downloadApiFile({
    required String path,
    required String savePath,
    ProgressCallback? onProgress,
    CancelToken? cancelToken,
  }) =>
      _guard(() {
        final target = resolveApiPath(path);
        if (target == null) {
          throw const AppException(
            AppErrorKind.notFound,
            "This file isn't available yet.",
          );
        }
        return dio.download(
          target,
          savePath,
          onReceiveProgress: onProgress,
          cancelToken: cancelToken,
          options: Options(headers: {'Accept': '*/*'}),
        );
      });

  /// Fetches a view-only file (lesson file, assignment attachment) into
  /// memory for the in-app viewer. Asks for `inline=1`; the bytes are never
  /// written to the offline downloads folder.
  Future<FileBytes> fetchFileBytes({
    required String path,
    ProgressCallback? onProgress,
    CancelToken? cancelToken,
  }) =>
      _guard(() async {
        final target = resolveApiPath(path);
        if (target == null) {
          throw const AppException(
            AppErrorKind.notFound,
            "This file isn't available yet.",
          );
        }
        final response = await dio.get<List<int>>(
          target,
          queryParameters: const {'inline': 1},
          onReceiveProgress: onProgress,
          cancelToken: cancelToken,
          options: Options(
            responseType: ResponseType.bytes,
            headers: {'Accept': '*/*'},
            receiveTimeout: const Duration(minutes: 3),
          ),
        );
        final data = response.data ?? const <int>[];
        return FileBytes(
          data is Uint8List ? data : Uint8List.fromList(data),
          contentType: response.headers.value('content-type'),
        );
      });

  /// Absolute `inline=1` URL for streaming a view-only file in a player
  /// (sent with [authHeaders]); null when [path] isn't an API path.
  Uri? inlineFileUri(String path) {
    final target = resolveApiPath(path);
    if (target == null) return null;
    final uri = Uri.parse(
      Uri.parse(target).hasScheme ? target : '${AppConfig.apiBaseUrl}$target',
    );
    return uri.replace(queryParameters: {...uri.queryParameters, 'inline': '1'});
  }

  /// Bearer header for players that fetch API files themselves.
  Future<Map<String, String>> authHeaders() async {
    final token = await getToken();
    return {
      'Accept': '*/*',
      if (token != null) 'Authorization': 'Bearer $token',
    };
  }

  /// Returns a Dio path for [value] if it is a relative API path or an
  /// absolute URL on the API host; otherwise null.
  String? resolveApiPath(String? value) {
    final text = value?.trim() ?? '';
    if (text.isEmpty) return null;

    final uri = Uri.tryParse(text);
    if (uri == null) return null;

    if (!uri.hasScheme) {
      if (text.startsWith('/storage/')) return null;
      return text.startsWith('/') ? text : '/$text';
    }

    if (uri.host != _apiUri.host) return null;
    if (!uri.path.startsWith(_apiUri.path)) return null;
    return text;
  }

  /// PUT /lessons/{id}/progress. Response: `lesson_id`, `completed`,
  /// `completed_at`, `course_progress_percent`, `course_status`.
  Future<Map<String, dynamic>> markLessonProgress({
    required int lessonId,
    required bool completed,
    int seconds = 0,
  }) =>
      _guard(() async {
        final response = await dio.put(
          '/lessons/$lessonId/progress',
          data: {
            'completed': completed,
            // Reading time is sent separately as time_spent_seconds_delta
            // (ReadingTimeService); legacy seconds only when given.
            if (seconds > 0) 'time_spent_seconds': seconds,
          },
        );
        return _mapResponse(response.data);
      });

  // =========================================================
  // ASSIGNMENTS
  // =========================================================

  Future<Map<String, dynamic>> assignments({int page = 1}) =>
      _getMap('/assignments', query: {'page': page});

  /// POST /assignments/{id}/extension-requests -> 201 `{extension_request}`.
  Future<Map<String, dynamic>> requestExtension({
    required int assessmentId,
    required String reason,
    DateTime? requestedDueAt,
  }) =>
      _guard(() async {
        final response = await dio.post(
          '/assignments/$assessmentId/extension-requests',
          data: {
            'reason': reason.trim(),
            if (requestedDueAt != null)
              'requested_due_at': requestedDueAt.toUtc().toIso8601String(),
          },
        );
        return _mapResponse(response.data);
      });

  /// POST /assignments/{id}/submit (multipart). One file goes as the legacy
  /// `submission_file`; several go as `submission_files[]` (max 10). A 422
  /// names the failing file as `submission_files.N`.
  Future<Map<String, dynamic>> submitAssignment({
    required int assessmentId,
    String? text,
    String? localFilePath,
    List<String> localFilePaths = const [],
    String? clientSubmissionId,
    String? clientCreatedAt,
  }) =>
      _guard(() async {
        final files = <MultipartFile>[];
        final paths = <String>{
          if (localFilePath != null) localFilePath,
          ...localFilePaths,
        };

        for (final path in paths) {
          if (path.trim().isEmpty) continue;
          final localFile = File(path);
          if (await localFile.exists()) {
            files.add(await MultipartFile.fromFile(
              localFile.path,
              filename: localFile.uri.pathSegments.last,
            ));
          }
        }

        final form = FormData.fromMap({
          if (text != null && text.trim().isNotEmpty)
            'submission_text': text.trim(),
          if (clientSubmissionId != null &&
              clientSubmissionId.trim().isNotEmpty)
            'client_submission_id': clientSubmissionId.trim(),
          // Only honoured with client_submission_id (queued submissions).
          if (clientSubmissionId != null &&
              clientCreatedAt != null &&
              clientCreatedAt.trim().isNotEmpty)
            'client_created_at': clientCreatedAt.trim(),
          if (files.length == 1) 'submission_file': files.single,
        });
        if (files.length > 1) {
          form.files.addAll(files.map((f) => MapEntry('submission_files[]', f)));
        }

        final response = await dio.post(
          '/assignments/$assessmentId/submit',
          data: form,
          options: Options(contentType: 'multipart/form-data'),
        );
        return _mapResponse(response.data);
      });

  // =========================================================
  // MENTORSHIP, JOBS, EVENTS, ANNOUNCEMENTS
  // =========================================================

  Future<Map<String, dynamic>> mentorship() => _getMap('/mentorship');

  /// POST /mentorship/sessions/{id}/attendance `{attended}` (sessions from
  /// the past 14 days only).
  Future<Map<String, dynamic>> recordAttendance({
    required int sessionId,
    required bool attended,
  }) =>
      _guard(() async {
        final response = await dio.post(
          '/mentorship/sessions/$sessionId/attendance',
          data: {'attended': attended},
        );
        return _mapResponse(response.data);
      });

  /// POST /mentorship/assistant -> `{message, source}`. The AI call can take
  /// up to a minute, so the receive timeout is raised for this request only.
  Future<Map<String, dynamic>> mentorshipAssistant({
    required String message,
    List<Map<String, String>> history = const [],
  }) =>
      _guard(() async {
        final response = await dio.post(
          '/mentorship/assistant',
          data: {'message': message, 'history': history},
          options: Options(receiveTimeout: const Duration(seconds: 90)),
        );
        return _mapResponse(response.data);
      });

  /// GET /mentorship/assistant -> `{enabled, messages: [{id, role, content,
  /// saved, actions: [...]}]}` (oldest first).
  Future<Map<String, dynamic>> mentorshipAssistantHistory() =>
      _getMap('/mentorship/assistant');

  /// GET /mentorship/assistant/plan -> `{data: [step], meta}`. [status] is
  /// `approved` (planned) or `completed`; null lists both.
  Future<Map<String, dynamic>> mentorshipAssistantPlan({String? status, int page = 1}) =>
      _getMap('/mentorship/assistant/plan', query: {
        'page': page,
        if (status != null) 'status': status,
      });

  /// GET /mentorship/assistant/saved -> `{data: [{id, content, saved_at}], meta}`.
  Future<Map<String, dynamic>> mentorshipAssistantSaved({int page = 1}) =>
      _getMap('/mentorship/assistant/saved', query: {'page': page});

  /// PATCH /mentorship/assistant/messages/{id}/save -> `{id, saved}` (toggles).
  Future<Map<String, dynamic>> toggleMentorAnswerSaved(int messageId) => _guard(() async {
        final response = await dio.patch('/mentorship/assistant/messages/$messageId/save');
        return _mapResponse(response.data);
      });

  /// DELETE /mentorship/assistant/history. Saved answers and approved steps are kept.
  Future<Map<String, dynamic>> clearMentorHistory() => _guard(() async {
        final response = await dio.delete('/mentorship/assistant/history');
        return _mapResponse(response.data);
      });

  /// POST /mentorship/assistant/actions/{id}/approve -> the updated step; it is
  /// added to her calendar. [dueOn] is `YYYY-MM-DD`, today or later.
  Future<Map<String, dynamic>> approveMentorStep(int stepId, {required String title, required String dueOn}) =>
      _guard(() async {
        final response = await dio.post('/mentorship/assistant/actions/$stepId/approve', data: {
          'title': title,
          'due_on': dueOn,
        });
        return _mapResponse(response.data);
      });

  /// POST /mentorship/assistant/actions/{id}/dismiss -> the updated step.
  Future<Map<String, dynamic>> dismissMentorStep(int stepId) => _guard(() async {
        final response = await dio.post('/mentorship/assistant/actions/$stepId/dismiss');
        return _mapResponse(response.data);
      });

  /// POST /mentorship/assistant/actions/{id}/complete -> toggles done / planned.
  Future<Map<String, dynamic>> toggleMentorStepDone(int stepId) => _guard(() async {
        final response = await dio.post('/mentorship/assistant/actions/$stepId/complete');
        return _mapResponse(response.data);
      });

  // =========================================================
  // PERSONAL GOALS AND PROGRESS TRACKING
  // =========================================================

  /// GET /goals -> `{goals: [...], summary: {...}}`.
  Future<Map<String, dynamic>> goals() => _getMap('/goals');

  /// POST /goals -> 201 `{message, goal}`.
  Future<Map<String, dynamic>> createGoal(Map<String, dynamic> data) =>
      _guard(() async {
        final response = await dio.post('/goals', data: data);
        return _mapResponse(response.data);
      });

  /// PUT /goals/{id} (partial) -> `{message, goal}`.
  Future<Map<String, dynamic>> updateGoal(int id, Map<String, dynamic> data) =>
      _guard(() async {
        final response = await dio.put('/goals/$id', data: data);
        return _mapResponse(response.data);
      });

  /// PUT /goals/{id}/progress `{current_value?, progress_percent?, status?}`.
  Future<Map<String, dynamic>> updateGoalProgress(
    int id,
    Map<String, dynamic> data,
  ) =>
      _guard(() async {
        final response = await dio.put('/goals/$id/progress', data: data);
        return _mapResponse(response.data);
      });

  /// DELETE /goals/{id}.
  Future<void> deleteGoal(int id) => _guard(() async {
        await dio.delete('/goals/$id');
      });

  Future<Map<String, dynamic>> jobs({int page = 1, String? search}) =>
      _getMap('/jobs', query: {
        'page': page,
        if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
      });

  Future<Map<String, dynamic>> careerDocuments() => _getMap('/career/documents');

  Future<Map<String, dynamic>> certificates({int page = 1, int? courseId}) =>
      _getMap('/certificates', query: {'page':page, if (courseId != null) 'course_id':courseId});

  Future<Map<String, dynamic>> shareCertificate({required String type, required int id}) =>
      _guard(() async {
        final response = await dio.post('/certificates/$type/$id/share');
        return _mapResponse(response.data);
      });

  Future<Map<String, dynamic>> uploadPortfolioFile(int resumeId, String path) => _guard(() async {
    final response = await dio.post('/career/resumes/$resumeId/portfolio-files',
      data: FormData.fromMap({'file': await MultipartFile.fromFile(path)}));
    return Map<String, dynamic>.from(_mapResponse(response.data)['file'] as Map);
  });

  Future<void> deletePortfolioFile(int resumeId, int fileId) => _guard(() async {
    await dio.delete('/career/resumes/$resumeId/portfolio-files/$fileId');
  });

  Future<Map<String, dynamic>> saveCareerDocument({
    required bool resume,
    int? id,
    required Map<String, dynamic> data,
  }) => _guard(() async {
    final path = '/career/${resume ? 'resumes' : 'cover-letters'}';
    final response = id == null ? await dio.post(path, data: data) : await dio.put('$path/$id', data: data);
    return _mapResponse(response.data);
  });

  Future<Map<String, dynamic>> uploadCareerDocument({required bool resume, required String localPath}) =>
      _guard(() async {
        final response = await dio.post('/career/uploads/${resume ? 'resume' : 'cover-letter'}',
          data: FormData.fromMap({'file': await MultipartFile.fromFile(localPath)}),
          options: Options(sendTimeout: const Duration(seconds: 90), receiveTimeout: const Duration(seconds: 90)));
        return Map<String, dynamic>.from(_mapResponse(response.data)['upload'] as Map);
      });

  Future<Map<String, dynamic>> careerUpload({required bool resume, required int id}) =>
      _guard(() async {
        final data = await _getMap('/career/uploads/${resume ? 'resume' : 'cover-letter'}/$id');
        return Map<String, dynamic>.from(data['upload'] as Map);
      });

  Future<Map<String, dynamic>> importCareerUpload({required bool resume, required int id, required Map<String, dynamic> data}) =>
      _guard(() async {
        final response = await dio.post('/career/uploads/${resume ? 'resume' : 'cover-letter'}/$id/import', data: {'data': data});
        return Map<String, dynamic>.from(_mapResponse(response.data)['document'] as Map);
      });

  Future<Map<String, dynamic>> retryCareerUpload({required bool resume, required int id}) =>
      _guard(() async {
        final response = await dio.post('/career/uploads/${resume ? 'resume' : 'cover-letter'}/$id/retry');
        return Map<String, dynamic>.from(_mapResponse(response.data)['upload'] as Map);
      });

  Future<void> deleteCareerUpload({required bool resume, required int id}) =>
      _guard(() async { await dio.delete('/career/uploads/${resume ? 'resume' : 'cover-letter'}/$id'); });

  Future<Map<String, dynamic>> assistCareerDocument({required bool resume, required int id,
      required String action, required Map<String, dynamic> data, String? jobDescription, String? instructions}) =>
      _guard(() async {
        final response = await dio.post('/career/documents/${resume ? 'resume' : 'cover-letter'}/$id/ai',
          data: {'action': action, 'data': data, if (jobDescription != null) 'job_description': jobDescription,
            if (instructions != null) 'instructions': instructions},
          options: Options(receiveTimeout: const Duration(seconds: 90)));
        return _mapResponse(response.data);
      });

  Future<void> deleteCareerDocument({required bool resume, required int id}) =>
      _guard(() async {
        await dio.delete('/career/${resume ? 'resumes' : 'cover-letters'}/$id');
      });

  Future<Map<String, dynamic>> shareCareerDocument({required bool resume, required int id}) =>
      _guard(() async {
        final response = await dio.post('/career/documents/${resume ? 'resume' : 'cover-letter'}/$id/share');
        return _mapResponse(response.data);
      });

  Future<Map<String, dynamic>> saveJob(int jobId) => _guard(() async {
        final response = await dio.post('/jobs/$jobId/save');
        return _mapResponse(response.data);
      });

  Future<Map<String, dynamic>> unsaveJob(int jobId) => _guard(() async {
        final response = await dio.delete('/jobs/$jobId/save');
        return _mapResponse(response.data);
      });

  Future<Map<String, dynamic>> events({int page = 1}) =>
      _getMap('/events', query: {'page': page});

  Future<Map<String, dynamic>> announcements({int page = 1}) =>
      _getMap('/announcements', query: {'page': page});

  // =========================================================
  // NOTIFICATIONS
  // =========================================================

  Future<Map<String, dynamic>> notifications({int page = 1}) =>
      _getMap('/notifications', query: {'page': page});

  /// Guide links shown under the sign-in form, grouped by audience.
  Future<List<Map<String, dynamic>>> loginGuides() async {
    final response = await dio.get(rootUrl('login-guides'));
    final groups = response.data is Map ? response.data['guides'] : null;
    return groups is List ? [for (final g in groups.whereType<Map>()) Map<String, dynamic>.from(g)] : const [];
  }

  Future<Map<String, dynamic>> markNotificationRead(dynamic notificationId) =>
      _guard(() async {
        final response = await dio.put('/notifications/$notificationId/read');
        return _mapResponse(response.data);
      });

  // =========================================================
  // PUSH NOTIFICATIONS / DEVICE TOKEN
  // =========================================================

  /// POST /device-token (`fcm_token` is accepted as an alias of `token`).
  Future<Map<String, dynamic>> registerDeviceToken({
    required String deviceId,
    required String token,
    required String platform,
    String? appVersion,
  }) =>
      _guard(() async {
        final response = await dio.post(
          await isWorkspace() ? rootUrl('workspace/device-token') : '/device-token',
          data: {
            'device_id': deviceId.trim(),
            'token': token.trim(),
            'platform': platform.trim(),
            'app_version': (appVersion ?? AppConfig.appVersion).trim(),
          },
        );
        return _mapResponse(response.data);
      });

  /// DELETE /device-token with `{device_id}`.
  Future<void> unregisterDeviceToken({required String deviceId}) =>
      _guard(() async {
        await dio.delete(
          await isWorkspace() ? rootUrl('workspace/device-token') : '/device-token',
          data: {'device_id': deviceId.trim()},
        );
      });

  // =========================================================
  // HELPERS
  // =========================================================

  Map<String, dynamic> _mapResponse(dynamic response) {
    if (response == null) return <String, dynamic>{};
    if (response is Map<String, dynamic>) return response;
    if (response is Map) return Map<String, dynamic>.from(response);
    return <String, dynamic>{'data': response};
  }
}
