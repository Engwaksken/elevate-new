import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';

/// A card that shows only its [header] until tapped, then reveals [children].
///
/// Used by long lists (assignments, jobs, career documents) so each item
/// takes one or two lines until the participant wants its details. Pass a
/// [storageKey] to keep the open/closed state while the list scrolls or the
/// screen rebuilds.
class CollapsibleCard extends StatefulWidget {
  const CollapsibleCard({
    super.key,
    required this.header,
    required this.children,
    this.trailing,
    this.initiallyExpanded = false,
    this.storageKey,
    this.semanticLabel,
    this.padding = const EdgeInsets.all(AppSpacing.lg),
  });

  /// Always visible; tapping it toggles the card.
  final Widget header;

  /// Shown only while expanded.
  final List<Widget> children;

  /// Sits between the header and the chevron with its own tap (e.g. a save
  /// button), so it doesn't toggle the card.
  final Widget? trailing;

  final bool initiallyExpanded;
  final String? storageKey;

  /// What screen readers announce for the header, e.g. the item's title.
  final String? semanticLabel;
  final EdgeInsetsGeometry padding;

  @override
  State<CollapsibleCard> createState() => _CollapsibleCardState();
}

class _CollapsibleCardState extends State<CollapsibleCard> {
  late bool _expanded;

  PageStorageBucket? get _bucket => PageStorage.maybeOf(context);
  Object get _identifier => 'collapsible:${widget.storageKey}';

  @override
  void initState() {
    super.initState();
    _expanded = widget.initiallyExpanded;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (widget.storageKey == null) return;
    final saved = _bucket?.readState(context, identifier: _identifier);
    if (saved is bool) _expanded = saved;
  }

  void _toggle() {
    setState(() => _expanded = !_expanded);
    if (widget.storageKey != null) {
      _bucket?.writeState(context, _expanded, identifier: _identifier);
    }
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final header = Semantics(
      button: true,
      expanded: _expanded,
      label: widget.semanticLabel,
      hint: _expanded ? 'Tap to collapse' : 'Tap to expand',
      child: InkWell(
        onTap: _toggle,
        borderRadius: BorderRadius.circular(AppRadius.md),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          children: [
            Expanded(child: widget.header),
            if (widget.trailing != null) widget.trailing!,
            AnimatedRotation(
              turns: _expanded ? 0.5 : 0,
              duration: const Duration(milliseconds: 200),
              child: Icon(Icons.expand_more_rounded,
                  color: scheme.onSurfaceVariant),
            ),
          ],
        ),
      ),
    );

    return Card(
      child: Padding(
        padding: widget.padding,
        child: AnimatedSize(
          duration: const Duration(milliseconds: 200),
          curve: Curves.easeInOut,
          alignment: Alignment.topCenter,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              header,
              if (_expanded) ...widget.children,
            ],
          ),
        ),
      ),
    );
  }
}
