import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/models/appointment.dart';
import '../../appointments/ui/booking_details_page.dart';
import '../../marketplace/models/marketplace.dart';

/// The receipt screen from the design: a tick, what was booked, and two ways on.
class BookingConfirmedPage extends StatelessWidget {
  const BookingConfirmedPage({
    required this.outcome,
    required this.offering,
    required this.slot,
    required this.providerName,
    required this.serviceName,
    super.key,
  });

  final BookingOutcome outcome;
  final Offering offering;
  final Slot slot;
  final String providerName;
  final String serviceName;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;

    return Scaffold(
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.xl),
          child: Column(
            children: <Widget>[
              const SizedBox(height: AppSpacing.xxxl),
              // The visit is booked, not confirmed: the mark is the app's teal, the
              // same family as the confirmed phone, never the coral that belongs to
              // what you press. It draws itself once, quickly, and holds still after
              // that - and it is simply there, already drawn, when the system asks
              // for motion to be reduced.
              const _DrawnTick(),
              const SizedBox(height: AppSpacing.xl),
              // The mark first, the words after it: a confirmation that arrives all at
              // once is a flash, and the eye has not reached the tick yet.
              _AfterTheMark(
                child: Column(
                  children: <Widget>[
                    Text(
                      l10n.t('booking.confirmedTitle'),
                      style: Theme.of(context).textTheme.headlineSmall,
                    ),
                    const SizedBox(height: AppSpacing.xs),
                    Text(
                      l10n.t('booking.confirmedBody'),
                      textAlign: TextAlign.center,
                      style: const TextStyle(
                        fontSize: 13,
                        color: AppColors.muted,
                        height: 1.5,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: AppSpacing.xl),
              Container(
                padding: const EdgeInsets.all(AppSpacing.lg),
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(AppRadius.card),
                  border: Border.all(color: AppColors.border),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      offering.doctorName ?? providerName,
                      style: const TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      '$serviceName · $providerName',
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.muted,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    Row(
                      children: <Widget>[
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: <Widget>[
                              Text(
                                formatDayTime(slot.startsAt, locale),
                                style: const TextStyle(
                                  fontSize: 13,
                                  fontWeight: FontWeight.w500,
                                ),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                l10n.t('clinics.minutes', <String, Object?>{
                                  'count': offering.durationMinutes,
                                }),
                                style: const TextStyle(
                                  fontSize: 12,
                                  color: AppColors.muted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: <Widget>[
                            Text(
                              formatMoney(
                                offering.priceMinor,
                                offering.currency,
                                locale,
                              ),
                              style: const TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w600,
                                color: AppColors.primary,
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              l10n.t('booking.payAtClinicCash'),
                              style: const TextStyle(
                                fontSize: 11,
                                color: AppColors.muted,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                    if (outcome.reference != null) ...<Widget>[
                      const SizedBox(height: AppSpacing.md),
                      Text(
                        '${l10n.t('booking.reference')}: ${outcome.reference}',
                        style: const TextStyle(
                          fontSize: 12,
                          color: AppColors.muted,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              const Spacer(),
              FilledButton(
                onPressed: outcome.appointmentId == null
                    ? null
                    : () => Navigator.of(context).pushReplacement(
                        MaterialPageRoute<void>(
                          builder: (_) => BookingDetailsPage(
                            appointmentId: outcome.appointmentId!,
                          ),
                        ),
                      ),
                child: Text(l10n.t('booking.viewBooking')),
              ),
              const SizedBox(height: AppSpacing.sm),
              OutlinedButton(
                onPressed: () =>
                    Navigator.of(context).popUntil((route) => route.isFirst),
                child: Text(l10n.t('booking.backHome')),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The mark: a circle and a tick, drawn once.
///
/// One animation, under a second, and no bounce: the tick is a receipt, not a
/// celebration. A patient who asked the system for reduced motion gets the finished
/// mark with no animation at all, which is the only honest way to respect it.
/// The mark, drawn a beat after the screen appears.
///
/// The screen is on the phone before the eye is: starting the draw on the first frame
/// means it is over before anyone sees it. A short beat, then the circle, then the tick
/// following it - about nine tenths of a second in all, so it reads as a confirmation
/// rather than a flash. Reduced motion gets the finished mark and no waiting.
class _DrawnTick extends StatefulWidget {
  const _DrawnTick();

  @override
  State<_DrawnTick> createState() => _DrawnTickState();
}

class _DrawnTickState extends State<_DrawnTick> {
  /// The beat before the mark starts.
  static const Duration _beat = Duration(milliseconds: 200);

  /// The draw itself: the circle, then the tick behind it.
  static const Duration _draw = Duration(milliseconds: 900);

  bool _started = false;

  @override
  void initState() {
    super.initState();
    if (WidgetsBinding.instance.platformDispatcher.accessibilityFeatures.disableAnimations) {
      _started = true;
      return;
    }
    Future<void>.delayed(_beat, () {
      if (mounted) {
        setState(() => _started = true);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final bool still = MediaQuery.of(context).disableAnimations;

    // Before the beat, the mark is not drawn at all. It used to be drawn with a
    // one-millisecond animation that finished instantly, and the real draw then had
    // nothing left to animate - which is why the screen looked static while the words
    // still waited a second for a tick that had already appeared.
    if (!_started) {
      return SizedBox(
        width: 72,
        height: 72,
        child: CustomPaint(painter: _TickPainter(progress: still ? 1 : 0)),
      );
    }

    return SizedBox(
      width: 72,
      height: 72,
      child: TweenAnimationBuilder<double>(
        tween: Tween<double>(begin: 0, end: 1),
        duration: still ? Duration.zero : _draw,
        curve: Curves.easeOutCubic,
        builder: (BuildContext context, double progress, Widget? child) {
          return CustomPaint(
            painter: _TickPainter(progress: progress),
          );
        },
      ),
    );
  }
}

/// The words under the mark, arriving once it has settled.
class _AfterTheMark extends StatefulWidget {
  const _AfterTheMark({required this.child});

  final Widget child;

  /// The beat plus the draw: the mark is finished when these words start.
  static const Duration settle = Duration(milliseconds: 1150);

  @override
  State<_AfterTheMark> createState() => _AfterTheMarkState();
}

class _AfterTheMarkState extends State<_AfterTheMark> {
  bool _shown = false;

  @override
  void initState() {
    super.initState();
    if (WidgetsBinding.instance.platformDispatcher.accessibilityFeatures.disableAnimations) {
      _shown = true;
      return;
    }
    Future<void>.delayed(_AfterTheMark.settle, () {
      if (mounted) {
        setState(() => _shown = true);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final bool still = MediaQuery.of(context).disableAnimations;
    return AnimatedOpacity(
      opacity: _shown ? 1 : 0,
      duration: still ? Duration.zero : const Duration(milliseconds: 240),
      curve: Curves.easeOut,
      child: widget.child,
    );
  }
}

class _TickPainter extends CustomPainter {
  const _TickPainter({required this.progress});

  /// 0 to 1: the circle first, then the tick.
  final double progress;

  @override
  void paint(Canvas canvas, Size size) {
    final center = Offset(size.width / 2, size.height / 2);
    final radius = size.width / 2;

    canvas.drawCircle(center, radius, Paint()..color = AppColors.primarySoft);

    final circle = (progress / 0.55).clamp(0.0, 1.0);
    final tick = ((progress - 0.55) / 0.45).clamp(0.0, 1.0);

    if (circle > 0) {
      canvas.drawArc(
        Rect.fromCircle(center: center, radius: radius - 1),
        -1.5708,
        6.2832 * circle,
        false,
        Paint()
          ..color = AppColors.tealDark
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2
          ..strokeCap = StrokeCap.round,
      );
    }

    if (tick > 0) {
      // The tick is one polyline, drawn from its start to its end.
      final path = Path()
        ..moveTo(size.width * 0.30, size.height * 0.52)
        ..lineTo(size.width * 0.44, size.height * 0.66)
        ..lineTo(size.width * 0.71, size.height * 0.36);

      final metric = path.computeMetrics().first;

      canvas.drawPath(
        metric.extractPath(0, metric.length * tick),
        Paint()
          ..color = AppColors.tealDark
          ..style = PaintingStyle.stroke
          ..strokeWidth = 3
          ..strokeCap = StrokeCap.round
          ..strokeJoin = StrokeJoin.round,
      );
    }
  }

  @override
  bool shouldRepaint(_TickPainter old) => old.progress != progress;
}
