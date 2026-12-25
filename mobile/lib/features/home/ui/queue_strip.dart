import 'dart:async';

import 'package:flutter/material.dart';

import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/models/queue_place.dart';

/// «أنت رقم ٢ في الطابور · الوقت المتوقع نحو ٣٠ دقيقة», while the patient is in
/// the building.
///
/// The strip asks the API again every minute and says nothing at all when the
/// visit is not one it can speak about: a patient who has not arrived has no
/// place, and a visit that finished has no wait. It is a line, not a card -
/// the queue is a fact about the visit, not another block on the screen.
class QueueStrip extends StatefulWidget {
  const QueueStrip({
    required this.load,
    this.pollEvery = const Duration(seconds: 60),
    super.key,
  });

  /// The visit's queue, asked for again on every tick.
  final Future<QueuePlace?> Function() load;
  final Duration pollEvery;

  @override
  State<QueueStrip> createState() => _QueueStripState();
}

class _QueueStripState extends State<QueueStrip> {
  QueuePlace? _place;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    unawaited(_refresh());
    _timer = Timer.periodic(widget.pollEvery, (_) => unawaited(_refresh()));
  }

  Future<void> _refresh() async {
    try {
      final place = await widget.load();
      if (mounted) setState(() => _place = place);
    } catch (_) {
      // A strip that cannot read its own number says nothing: the visit itself
      // is still on the screen, and an error line about a queue would be noise.
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final QueuePlace? place = _place;

    if (place == null || !place.isVisible) return const SizedBox.shrink();

    final L10n l10n = L10n.of(context);
    final String line = _line(l10n, place);

    return Padding(
      padding: const EdgeInsets.fromLTRB(
        AppSpacing.lg,
        AppSpacing.sm,
        AppSpacing.lg,
        AppSpacing.sm,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          // One live dot, the only colour on the line: something is happening now.
          Padding(
            padding: const EdgeInsets.only(top: 5),
            child: Container(
              width: 7,
              height: 7,
              decoration: const BoxDecoration(
                color: AppColors.primary,
                shape: BoxShape.circle,
              ),
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Text(
              line,
              style: const TextStyle(fontSize: 13, color: AppColors.text),
            ),
          ),
        ],
      ),
    );
  }

  String _line(L10n l10n, QueuePlace place) => queueLine(l10n, place);
}

/// The one line the strip says, in the patient's own words.
///
/// It is a function rather than a method so the words can be held to a test
/// without a screen: the numbers come from the API, the sentence is ours.
String queueLine(L10n l10n, QueuePlace place) {
  if (place.isWithDoctor) return l10n.t('queue.now');

  final int? position = place.position;
  final String where = position == null
      ? l10n.t('queue.waiting')
      : l10n.t('queue.place', <String, Object?>{'n': position});

  final int? minutes = place.estimatedMinutes;
  final String wait = minutes == null
      ? l10n.t('queue.unknown')
      : l10n.t('queue.wait', <String, Object?>{'m': minutes});

  return '$where · $wait';
}
