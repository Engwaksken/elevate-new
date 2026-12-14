import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/network/app_exception.dart';
import '../core/theme/app_theme.dart';
import '../services/workspace_api.dart';
import '../widgets/feedback.dart';
import '../widgets/state_views.dart';

/// Loads a workspace response and shows loading, error (with Retry) and
/// pull-to-refresh around [builder]. Call `reload` after a change.
class WorkspaceLoader extends StatefulWidget {
  const WorkspaceLoader({
    super.key,
    required this.load,
    required this.builder,
  });

  final Future<Map<String, dynamic>> Function() load;
  final Widget Function(BuildContext context, Map<String, dynamic> data, Future<void> Function() reload) builder;

  @override
  State<WorkspaceLoader> createState() => WorkspaceLoaderState();
}

class WorkspaceLoaderState extends State<WorkspaceLoader> {
  Map<String, dynamic>? _data;
  Object? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    reload();
  }

  Future<void> reload() async {
    setState(() {
      _loading = _data == null;
      _error = null;
    });
    try {
      final data = await widget.load();
      if (mounted) setState(() => _data = data);
    } catch (error) {
      if (!mounted) return;
      if (_data == null) {
        setState(() => _error = error);
      } else {
        showErrorSnackBar(context, error, onRetry: reload);
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _data == null) return const LoadingSkeleton();
    if (_error != null && _data == null) return ErrorState(error: _error!, onRetry: reload);

    return RefreshIndicator(
      onRefresh: reload,
      child: widget.builder(context, _data ?? const {}, reload),
    );
  }
}

/// Runs a change, shows the server's message (or the error) and then
/// calls [onDone]. Returns true when it worked.
Future<bool> runWorkspaceAction(
  BuildContext context,
  Future<Map<String, dynamic>> Function() action, {
  Future<void> Function()? onDone,
  String fallback = 'Done.',
}) async {
  try {
    final result = await action();
    if (context.mounted) showAppSnackBar(context, WorkspaceApi.message(result, fallback));
    if (onDone != null) await onDone();
    return true;
  } catch (error) {
    if (context.mounted) showErrorSnackBar(context, error);
    return false;
  }
}

/// Opens a page of the website, signed in, and reports a failure.
Future<void> openWebsite(BuildContext context, String? path) async {
  try {
    await WorkspaceApi.instance.openOnWebsite(path);
  } catch (error) {
    if (context.mounted) showErrorSnackBar(context, error);
  }
}

/// A scrollable list that still pulls to refresh when short or empty.
class RefreshableList extends StatelessWidget {
  const RefreshableList({super.key, required this.children, this.padding});

  final List<Widget> children;
  final EdgeInsets? padding;

  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: padding ?? const EdgeInsets.fromLTRB(AppSpacing.page, AppSpacing.md, AppSpacing.page, 96),
      children: children,
    );
  }
}

/// Empty message inside a [RefreshableList].
class InlineEmpty extends StatelessWidget {
  const InlineEmpty({super.key, required this.icon, required this.message});

  final IconData icon;
  final String message;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xl),
      child: Column(
        children: [
          Icon(icon, size: 40, color: scheme.onSurfaceVariant),
          const SizedBox(height: AppSpacing.sm),
          Text(message, textAlign: TextAlign.center, style: TextStyle(color: scheme.onSurfaceVariant)),
        ],
      ),
    );
  }
}

/// Form shown in a bottom sheet with a title, fields and a primary action.
/// [onSubmit] returns true to close the sheet.
Future<void> showFormSheet(
  BuildContext context, {
  required String title,
  required String submitLabel,
  required Widget Function(BuildContext context, StateSetter setState, Map<String, String> errors) fields,
  required Future<bool> Function(Map<String, String> errors) onSubmit,
}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    useSafeArea: true,
    builder: (sheetContext) {
      var busy = false;
      var errors = <String, String>{};
      return StatefulBuilder(
        builder: (context, setState) => Padding(
          padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(AppSpacing.page, 0, AppSpacing.page, AppSpacing.xl),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Semantics(header: true, child: Text(title, style: Theme.of(context).textTheme.titleLarge)),
                const SizedBox(height: AppSpacing.lg),
                fields(context, setState, errors),
                const SizedBox(height: AppSpacing.lg),
                FilledButton(
                  onPressed: busy
                      ? null
                      : () async {
                          setState(() {
                            busy = true;
                            errors = {};
                          });
                          final fieldErrors = <String, String>{};
                          final ok = await onSubmit(fieldErrors);
                          if (!context.mounted) return;
                          if (ok) {
                            Navigator.of(sheetContext).pop();
                          } else {
                            setState(() {
                              busy = false;
                              errors = fieldErrors;
                            });
                          }
                        },
                  child: busy
                      ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
                      : Text(submitLabel),
                ),
              ],
            ),
          ),
        ),
      );
    },
  );
}

/// Sends a sheet's form: shows success and returns true, or fills [errors]
/// from a 422 (and shows other failures) and returns false.
Future<bool> submitSheet(
  BuildContext context,
  Map<String, String> errors,
  Future<Map<String, dynamic>> Function() action, {
  Future<void> Function()? onDone,
}) async {
  try {
    final result = await action();
    if (context.mounted) showAppSnackBar(context, WorkspaceApi.message(result));
    if (onDone != null) await onDone();
    return true;
  } catch (error) {
    final mapped = AppException.from(error);
    if (mapped.fieldErrors.isNotEmpty) {
      errors.addAll(mapped.fieldErrors);
    }
    if (context.mounted) showErrorSnackBar(context, error);
    return false;
  }
}

/// A read-only field that opens a date picker.
class DateField extends StatelessWidget {
  const DateField({
    super.key,
    required this.label,
    required this.value,
    required this.onChanged,
    this.errorText,
    this.firstDate,
    this.withTime = false,
  });

  final String label;
  final DateTime? value;
  final ValueChanged<DateTime> onChanged;
  final String? errorText;
  final DateTime? firstDate;
  final bool withTime;

  @override
  Widget build(BuildContext context) {
    final text = value == null ? '' : (formatDateTime(value!.toIso8601String(), withTime: withTime) ?? '');
    return InkWell(
      onTap: () async {
        final now = DateTime.now();
        final date = await showDatePicker(
          context: context,
          initialDate: value ?? now,
          firstDate: firstDate ?? DateTime(now.year - 1),
          lastDate: DateTime(now.year + 3),
        );
        if (date == null || !context.mounted) return;
        if (!withTime) {
          onChanged(date);
          return;
        }
        final time = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(value ?? now));
        if (time == null) return;
        onChanged(DateTime(date.year, date.month, date.day, time.hour, time.minute));
      },
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          errorText: errorText,
          suffixIcon: const Icon(Icons.calendar_today_outlined),
        ),
        isEmpty: text.isEmpty,
        child: Text(text),
      ),
    );
  }
}

/// yyyy-mm-dd for the API.
String apiDate(DateTime date) =>
    '${date.year.toString().padLeft(4, '0')}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';

/// yyyy-mm-dd HH:MM:00 (device local time) for the API.
String apiDateTime(DateTime date) =>
    '${apiDate(date)} ${date.hour.toString().padLeft(2, '0')}:${date.minute.toString().padLeft(2, '0')}:00';

/// Picks one supporting document (PDF, Word or image). Returns its path.
Future<String?> pickSupportingDocument() async {
  final result = await FilePicker.platform.pickFiles(
    type: FileType.custom,
    allowedExtensions: const ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'],
  );
  return result?.files.single.path;
}

/// Shows the chosen file with Remove, or a button to choose one.
class AttachmentPicker extends StatelessWidget {
  const AttachmentPicker({
    super.key,
    required this.path,
    required this.onChanged,
    this.label = 'Supporting document',
    this.required = false,
    this.errorText,
  });

  final String? path;
  final ValueChanged<String?> onChanged;
  final String label;
  final bool required;
  final String? errorText;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final name = path?.split(RegExp(r'[\\/]')).last;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(required ? '$label (required)' : '$label (optional)', style: Theme.of(context).textTheme.labelLarge),
        const SizedBox(height: AppSpacing.xs),
        if (name == null)
          OutlinedButton.icon(
            onPressed: () async => onChanged(await pickSupportingDocument()),
            icon: const Icon(Icons.attach_file),
            label: const Text('Choose a file'),
          )
        else
          Row(
            children: [
              const Icon(Icons.insert_drive_file_outlined),
              const SizedBox(width: AppSpacing.sm),
              Expanded(child: Text(name, overflow: TextOverflow.ellipsis)),
              TextButton(onPressed: () => onChanged(null), child: const Text('Remove')),
            ],
          ),
        Text('PDF, Word or image, up to 10 MB.', style: TextStyle(color: scheme.onSurfaceVariant, fontSize: 12)),
        if (errorText != null)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.xs),
            child: Text(errorText!, style: TextStyle(color: scheme.error, fontSize: 12)),
          ),
      ],
    );
  }
}

/// Pill tone for common workflow statuses.
PillTone toneFor(String? status) => switch (status) {
      'completed' || 'cleared' || 'hr_approved' || 'resolved' || 'hired' || 'published' || 'approved' || 'active' => PillTone.success,
      'rejected' || 'cancelled' || 'blocked' || 'closed' => PillTone.danger,
      'pending' || 'submitted' || 'supervisor_approved' || 'in_review' || 'pending_approval' || 'in_progress' => PillTone.warning,
      'overdue' => PillTone.danger,
      _ => PillTone.neutral,
    };
