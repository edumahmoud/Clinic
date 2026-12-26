import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/models/appointment.dart';
import '../../appointments/ui/booking_details_page.dart';
import '../../marketplace/models/marketplace.dart';

/// The receipt screen from the design: a tick, what was booked, and two ways on.
///
/// The screen arrives as a sequence, not a flash: the circle draws itself, the tick
/// follows it, the heading rises, the line under it a beat later, and the card last.
/// One controller drives all of it, so the parts cannot drift apart, and a patient who
/// asked the system for reduced motion gets the finished screen with no animation.
class BookingConfirmedPage extends StatefulWidget {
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
  State<BookingConfirmedPage> createState() => _BookingConfirmedPageState();
}

class _BookingConfirmedPageState extends State<BookingConfirmedPage>
    with SingleTickerProviderStateMixin {
  /// The whole sequence, in one timeline.
  static const Duration _total = Duration(milliseconds: 1250);

  late final AnimationController _run;

  @override
  void initState() {
    super.initState();
    final bool still =
        WidgetsBinding.instance.platformDispatcher.accessibilityFeatures.disableAnimations;
    _run = AnimationController(vsync: this, duration: _total, value: still ? 1 : 0);
    if (!still) {
      _run.forward();
    }
  }

  @override
  void dispose() {
    _run.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final BookingOutcome outcome = widget.outcome;
    final Offering offering = widget.offering;
    final Slot slot = widget.slot;
    final String providerName = widget.providerName;
    final String serviceName = widget.serviceName;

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
              _TickMark(run: _run),
              const SizedBox(height: AppSpacing.xl),
              // The mark first, the words after it: a confirmation that arrives all at
              // once is a flash, and the eye has not reached the tick yet.
              _Rise(
                run: _run,
                from: 0.52,
                to: 0.72,
                child: Text(
                  l10n.t('booking.confirmedTitle'),
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
              ),
              const SizedBox(height: AppSpacing.xs),
              _Rise(
                run: _run,
                from: 0.584,
                to: 0.784,
                child: Text(
                  l10n.t('booking.confirmedBody'),
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    fontSize: 13,
                    color: AppColors.muted,
                    height: 1.5,
                  ),
                ),
              ),
              const SizedBox(height: AppSpacing.xl),
              _Rise(
                run: _run,
                from: 0.80,
                to: 1.0,
                distance: 12,
                child: Container(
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

/// The mark, drawn as two strokes: the circle clockwise, then the tick along its path.
///
/// Both are one painter at two moments of the same timeline - the circle over the first
/// 400ms, the tick over the 250ms after it - so the tick starts exactly as the circle
/// closes and cannot drift out of step with it.
class _TickMark extends StatelessWidget {
  const _TickMark({required this.run});

  final Animation<double> run;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 72,
      height: 72,
      child: AnimatedBuilder(
        animation: run,
        builder: (BuildContext context, Widget? child) {
          final double t = run.value;
          final double circle =
              const Interval(0.0, 0.32, curve: Curves.easeOut).transform(t);
          final double tick =
              const Interval(0.32, 0.52, curve: Curves.easeOut).transform(t);

          return CustomPaint(
            painter: _TickPainter(progress: circle * 0.55 + tick * 0.45),
          );
        },
      ),
    );
  }
}

/// A piece of the sequence: fades in and rises the last few pixels, inside its window.
///
/// The window is part of one timeline rather than a timer of its own, so a slow frame
/// cannot make the parts arrive out of order. No overshoot and no bounce: this is a
/// receipt, and a receipt does not bounce.
class _Rise extends StatelessWidget {
  const _Rise({
    required this.run,
    required this.from,
    required this.to,
    required this.child,
    this.distance = 9,
  });

  final Animation<double> run;
  final double from;
  final double to;
  final Widget child;
  final double distance;

  @override
  Widget build(BuildContext context) {
    final Animation<double> step =
        CurvedAnimation(parent: run, curve: Interval(from, to, curve: Curves.easeOutCubic));

    return AnimatedBuilder(
      animation: step,
      child: child,
      builder: (BuildContext context, Widget? inner) {
        final double value = step.value;

        return Opacity(
          opacity: value,
          child: Transform.translate(
            offset: Offset(0, distance * (1 - value)),
            child: inner,
          ),
        );
      },
    );
  }
}

/// The two strokes: the circle, then the tick, at one progress value.
///
/// The first 55% of the progress is the circle and the rest is the tick, so the painter
/// only ever needs one number and the caller decides how the two are timed.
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
