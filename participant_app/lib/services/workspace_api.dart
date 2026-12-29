import 'dart:io';

import 'package:dio/dio.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/network/app_exception.dart';
import 'api_service.dart';

/// Client for the staff, mentor and employer workspace
/// (`/api/v1/workspace/...`). Every method throws [AppException] on failure.
class WorkspaceApi {
  WorkspaceApi._();

  static final WorkspaceApi instance = WorkspaceApi._();

  ApiService get _api => ApiService.instance;
  Dio get _dio => _api.dio;

  String _url(String path) => _api.rootUrl('workspace/$path');

  Future<T> _guard<T>(Future<T> Function() call) async {
    try {
      return await call();
    } on AppException {
      rethrow;
    } catch (error) {
      throw AppException.from(error);
    }
  }

  Map<String, dynamic> _map(dynamic data) {
    if (data is Map<String, dynamic>) return data;
    if (data is Map) return Map<String, dynamic>.from(data);
    return <String, dynamic>{'data': data};
  }

  Future<Map<String, dynamic>> _get(String path, [Map<String, dynamic>? query]) =>
      _guard(() async => _map((await _dio.get(_url(path), queryParameters: query)).data));

  Future<Map<String, dynamic>> _send(String method, String path, [Object? data]) =>
      _guard(() async => _map((await _dio.request(
            _url(path),
            data: data,
            options: Options(method: method),
          ))
              .data));

  /// The message the server sent back, for a snack bar.
  static String message(Map<String, dynamic> response, [String fallback = 'Done.']) =>
      response['message']?.toString() ?? fallback;

  // ------------------------------------------------------------------ home

  Future<Map<String, dynamic>> home() async {
    final data = await _get('home');
    final user = data['user'];
    if (user is Map) {
      // Keep the stored account (name, audiences) in step with the server.
      final stored = await _api.currentUser() ?? <String, dynamic>{};
      await _api.saveCurrentUser({...stored, ...Map<String, dynamic>.from(user)});
    }
    return data;
  }

  Future<Map<String, dynamic>> notifications({int page = 1}) =>
      _get('notifications', {'page': page});

  Future<void> markNotificationRead(int id) => _send('PUT', 'notifications/$id/read');

  Future<void> markAllNotificationsRead() => _send('PUT', 'notifications/read-all');

  Future<Map<String, dynamic>> markNotificationsRead(List<int> ids) =>
      _send('PUT', 'notifications/read-selected', {'ids': ids});

  /// Opens [path] on the website in the browser, already signed in.
  Future<void> openOnWebsite(String? path) => _guard(() async {
        final data = await _send('POST', 'web-link', {if (path != null) 'path': path});
        final url = data['url']?.toString();
        if (url == null) {
          throw const AppException(AppErrorKind.unknown, "We couldn't open the website. Please try again.");
        }
        final opened = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
        if (!opened) {
          throw const AppException(AppErrorKind.unknown, 'No browser is available to open the website.');
        }
      });

  // ----------------------------------------------------------------- tasks

  Future<Map<String, dynamic>> tasks({String view = 'today', String? week}) =>
      _get('tasks', {'view': view, if (week != null) 'week': week});

  Future<Map<String, dynamic>> addTask(Map<String, dynamic> fields) => _send('POST', 'tasks', fields);

  Future<Map<String, dynamic>> updateTask(int id, {required String status, String? outcome, num? progress}) =>
      _send('PUT', 'tasks/$id', {
        'status': status,
        if (outcome != null && outcome.trim().isNotEmpty) 'outcome': outcome.trim(),
        if (progress != null) 'progress_percent': progress,
      });

  Future<Map<String, dynamic>> moveTask(int id) => _send('POST', 'tasks/$id/move');

  // ------------------------------------------------------------------ KPIs

  Future<Map<String, dynamic>> kpis() => _get('kpis');

  Future<Map<String, dynamic>> addKpi(Map<String, dynamic> fields) => _send('POST', 'kpis', fields);

  Future<Map<String, dynamic>> updateKpi(int id, Map<String, dynamic> fields) => _send('PUT', 'kpis/$id', fields);

  Future<Map<String, dynamic>> deleteKpi(int id) => _send('DELETE', 'kpis/$id');

  Future<Map<String, dynamic>> submitKpis() => _send('POST', 'kpis/submit');

  Future<Map<String, dynamic>> reviewKpis(int employeeId, List<int> ids, {required bool approve, String? comment}) =>
      _send('POST', 'kpis/review/$employeeId', {
        'kpi_ids': ids,
        'decision': approve ? 'approve' : 'return',
        if (comment != null && comment.trim().isNotEmpty) 'review_comment': comment.trim(),
      });

  /// Staff whose KPIs this person may set.
  Future<Map<String, dynamic>> staffKpis({String search = '', int page = 1}) =>
      _get('staff-kpis', {'page': page, if (search.isNotEmpty) 'search': search});

  Future<Map<String, dynamic>> staffKpiPlan(int employeeId) => _get('staff-kpis/$employeeId');

  Future<Map<String, dynamic>> addStaffKpi(int employeeId, Map<String, dynamic> fields) =>
      _send('POST', 'staff-kpis/$employeeId', fields);

  Future<Map<String, dynamic>> updateStaffKpi(int id, Map<String, dynamic> fields) =>
      _send('PUT', 'staff-kpis/kpi/$id', fields);

  Future<Map<String, dynamic>> deleteStaffKpi(int id) => _send('DELETE', 'staff-kpis/kpi/$id');

  // -------------------------------------------------------- weekly reports

  Future<Map<String, dynamic>> weeklyReport({String? week}) =>
      _get('weekly-reports', {if (week != null) 'week': week});

  Future<Map<String, dynamic>> weeklyReportById(int id) => _get('weekly-reports/$id');

  Future<Map<String, dynamic>> teamWeeklyReports({String? week}) =>
      _get('weekly-reports/team', {if (week != null) 'week': week});

  Future<Map<String, dynamic>> saveWeeklyReport(String week, Map<String, dynamic> texts) =>
      _send('POST', 'weekly-reports', {'week': week, ...texts});

  /// Saves one activity, keyed by its task, with an optional evidence file.
  Future<Map<String, dynamic>> saveWeeklyActivity(String week, int taskId, Map<String, dynamic> fields, {String? filePath}) =>
      _guard(() async {
        final data = {
          'week': week,
          'items': {
            '$taskId': {
              ...fields,
              if (filePath != null)
                'file': await MultipartFile.fromFile(filePath, filename: File(filePath).uri.pathSegments.last),
            },
          },
        };
        return _send('POST', 'weekly-reports', filePath == null ? data : FormData.fromMap(data));
      });

  Future<Map<String, dynamic>> submitWeeklyReport(String week) => _send('POST', 'weekly-reports/submit', {'week': week});

  Future<Map<String, dynamic>> withdrawWeeklyReport(int id) => _send('POST', 'weekly-reports/$id/withdraw');

  Future<Map<String, dynamic>> reviewWeeklyReport(int id, {required bool accept, String? comment}) =>
      _send('POST', 'weekly-reports/$id/review', {
        'decision': accept ? 'accept' : 'return',
        if (comment != null && comment.trim().isNotEmpty) 'review_comment': comment.trim(),
      });

  Future<Map<String, dynamic>> orgChart() => _get('org-chart');

  // ----------------------------------------------------------------- leave

  Future<Map<String, dynamic>> leave() => _get('leave');

  /// Staff on approved leave in [month] ("2026-12"; this month when null).
  Future<Map<String, dynamic>> leaveCalendar({String? month, int? departmentId}) =>
      _get('leave-calendar', {if (month != null) 'month': month, if (departmentId != null) 'department_id': departmentId});

  Future<Map<String, dynamic>> applyForLeave({
    required int typeId,
    required String startDate,
    required String endDate,
    String? reason,
    String? attachmentPath,
  }) =>
      _guard(() async {
        final form = FormData.fromMap({
          'leave_type_id': typeId,
          'start_date': startDate,
          'end_date': endDate,
          if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
          if (attachmentPath != null)
            'attachment': await MultipartFile.fromFile(
              attachmentPath,
              filename: File(attachmentPath).uri.pathSegments.last,
            ),
        });
        return _map((await _dio.post(_url('leave'), data: form)).data);
      });

  Future<Map<String, dynamic>> withdrawLeave(int id) => _send('POST', 'leave/$id/withdraw');

  Future<Map<String, dynamic>> leaveApprovals() => _get('approvals/leave');

  Future<Map<String, dynamic>> approveLeave(int id) => _send('POST', 'approvals/leave/$id/approve');

  Future<Map<String, dynamic>> rejectLeave(int id, String? notes) =>
      _send('POST', 'approvals/leave/$id/reject', {if (notes != null && notes.trim().isNotEmpty) 'decision_notes': notes.trim()});

  // -------------------------------------------------- clearances, complaints

  Future<Map<String, dynamic>> clearances() => _get('exit-clearances');

  Future<Map<String, dynamic>> signClearance(int id, {required String name, String? remarks}) =>
      _send('POST', 'exit-clearances/$id/sign', {
        'signed_name': name.trim(),
        if (remarks != null && remarks.trim().isNotEmpty) 'remarks': remarks.trim(),
        'confirm': true,
      });

  Future<Map<String, dynamic>> flagClearance(int id, String issue) =>
      _send('POST', 'exit-clearances/$id/flag', {'issue': issue.trim()});

  Future<Map<String, dynamic>> complaints() => _get('complaints');

  Future<Map<String, dynamic>> sendComplaint({
    required String recipient,
    required String category,
    required String subject,
    required String details,
    String? attachmentPath,
  }) =>
      _guard(() async {
        final form = FormData.fromMap({
          'recipient': recipient,
          'category': category,
          'subject': subject.trim(),
          'details': details.trim(),
          if (attachmentPath != null)
            'attachment': await MultipartFile.fromFile(
              attachmentPath,
              filename: File(attachmentPath).uri.pathSegments.last,
            ),
        });
        return _map((await _dio.post(_url('complaints'), data: form)).data);
      });

  Future<Map<String, dynamic>> documentsToSign() => _get('signatures');

  // ---------------------------------------------------------------- mentor

  Future<Map<String, dynamic>> mentoring() => _get('mentoring');

  Future<Map<String, dynamic>> scheduleSession(int matchId, Map<String, dynamic> fields) =>
      _send('POST', 'mentoring/matches/$matchId/sessions', fields);

  Future<Map<String, dynamic>> completeSession(int sessionId, Map<String, dynamic> fields) =>
      _send('POST', 'mentoring/sessions/$sessionId/complete', fields);

  // -------------------------------------------------------------- employer

  Future<Map<String, dynamic>> employerJobs() => _get('employer/jobs');

  Future<Map<String, dynamic>> applications({int? jobId}) =>
      _get('employer/applications', {if (jobId != null) 'job': jobId});

  Future<Map<String, dynamic>> setApplicationStatus(int id, String status, {String? notes}) =>
      _send('PUT', 'employer/applications/$id/status', {
        'status': status,
        if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      });

  // ------------------------------------------------------------------ MEAL

  Future<Map<String, dynamic>> mealDashboard() => _get('meal');

  Future<Map<String, dynamic>> learningDashboard({int? courseId, int? cohortId}) => _get('learning', {
        if (courseId != null) 'course_id': courseId,
        if (cohortId != null) 'cohort_id': cohortId,
      });

  Future<Map<String, dynamic>> mealReports({String? type}) =>
      _get('meal/reports', {if (type != null) 'type': type});

  Future<Map<String, dynamic>> mealReport(int id) => _get('meal/reports/$id');

  Future<Map<String, dynamic>> generateReport(Map<String, dynamic> fields) => _send('POST', 'meal/reports', fields);

  Future<Map<String, dynamic>> approveReport(int id) => _send('POST', 'meal/reports/$id/approve');

  Future<Map<String, dynamic>> successStories() => _get('meal/stories');

  Future<Map<String, dynamic>> submitStory(Map<String, dynamic> fields) => _send('POST', 'meal/stories', fields);

  Future<Map<String, dynamic>> reviewStory(int id, String decision, {String? note}) =>
      _send('POST', 'meal/stories/$id/review', {
        'decision': decision,
        if (note != null && note.trim().isNotEmpty) 'review_note': note.trim(),
      });
}

/// Small helpers for the loosely typed JSON the workspace returns.
List<Map<String, dynamic>> listOf(dynamic value) => value is List
    ? value.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList()
    : <Map<String, dynamic>>[];

int intOf(dynamic value) => value is num ? value.toInt() : int.tryParse('$value') ?? 0;

/// A number or null (for rates the server leaves empty when there is no data).
double? doubleOf(dynamic value) => value is num ? value.toDouble() : double.tryParse('${value ?? ''}');
