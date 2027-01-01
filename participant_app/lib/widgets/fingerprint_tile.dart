import 'package:flutter/material.dart';

import '../services/biometric_auth_service.dart';
import 'feedback.dart';

/// The switch for fingerprint sign-in, for every kind of account. Hidden on
/// phones without a fingerprint or face reader.
class FingerprintTile extends StatefulWidget {
  const FingerprintTile({super.key, this.divider = false});

  /// Draws a line above the switch when it is shown.
  final bool divider;

  @override
  State<FingerprintTile> createState() => _FingerprintTileState();
}

class _FingerprintTileState extends State<FingerprintTile> {
  final _service = BiometricAuthService.instance;
  bool _shown = false;
  bool _enabled = false;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final enabled = await _service.isEnabled;
    final shown = enabled || await _service.isSupported;
    if (mounted) {
      setState(() {
        _enabled = enabled;
        _shown = shown;
      });
    }
  }

  Future<void> _set(bool on) async {
    setState(() => _busy = true);
    try {
      if (!on) {
        await _service.disable();
      } else if (!await _service.canEnable) {
        // A dialog, because the staff menu would cover a message at the bottom.
        if (mounted) await _explainSetup();
        return;
      } else if (!await _service.enable()) {
        _say('The fingerprint check was cancelled.');
        return;
      }
      if (!mounted) return;
      setState(() => _enabled = on);
      _say(on ? 'Done. Next time, open the app with your fingerprint.' : 'Fingerprint sign-in is off.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _explainSetup() => showDialog<void>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Add a fingerprint first'),
          content: const Text('Add a fingerprint or face in your phone settings, then turn this on.'),
          actions: [TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('OK'))],
        ),
      );

  void _say(String message) {
    if (mounted) showAppSnackBar(context, message);
  }

  @override
  Widget build(BuildContext context) {
    if (!_shown) return const SizedBox.shrink();
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (widget.divider) const Divider(indent: 16, endIndent: 16),
        SwitchListTile(
          secondary: const Icon(Icons.fingerprint),
          title: const Text('Fingerprint sign-in'),
          subtitle: const Text('Open the app with your fingerprint or face instead of your password.'),
          value: _enabled,
          onChanged: _busy ? null : _set,
        ),
      ],
    );
  }
}
