import 'package:flutter/material.dart';

import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/models/appointment.dart';
import '../../appointments/ui/booking_details_page.dart';
import '../../marketplace/models/marketplace.dart';

/// The receipt screen: the mark, what was booked, and two ways on.
///
/// One composed block rather than a small mark at the top and a card floating under it:
/// the mark anchors the screen, the heading and his line sit under it as one unit, and
/// the card follows with its facts on a grid. The booking number is the loudest thing in
/// the card, because it is the thing the patient reads out on the phone.
///
/// The screen arrives as a sequence, and the sequence starts when the screen is actually
/// on the glass - after the first frame is painted and the route has settled - not while
/// the push is still sliding in, where nobody ever saw it.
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

  /// The beat after the first painted frame, so the route transition has finished and
  /// the sequence begins on a screen somebody is already looking at.
  static const Duration _settle = Duration(milliseconds: 320);

  late final AnimationController _run;

  @override
  void initState() {
    super.initState();
    final bool still =
        WidgetsBinding.instance.platformDispatcher.accessibilityFeatures.disableAnimations;
    _run = AnimationController(vsync: this, duration: _total, value: still ? 1 : 0);

    if (!still) {
      // Post-frame, not initState: the first frame the patient can see is the empty
      // state, and the draw starts from there.
      WidgetsBinding.instance.addPostFrameCallback((_) {
        Future<void>.delayed(_settle, () {
          if (mounted) {
            _run.forward();
          }
        });
      });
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
        child: LayoutBuilder(
          builder: (BuildContext context, BoxConstraints constraints) {
            return SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.xl,
                AppSpacing.xxl,
                AppSpacing.xl,
                AppSpacing.lg,
              ),
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: constraints.maxHeight - 48),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: <Widget>[
                    // The mark is the anchor: it takes the room a receipt's stamp takes,
                    // and the block under it follows at a fixed distance instead of a
                    // gap that grew with the screen.
                    Center(child: _TickMark(run: _run)),
                    const SizedBox(height: AppSpacing.lg),
                    _Rise(
                      run: _run,
                      from: 0.52,
                      to: 0.72,
                      child: Text(
                        l10n.t('booking.confirmedTitle'),
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          fontSize: 20,
                          fontWeight: FontWeight.w700,
                          color: AppColors.text,
                          height: 1.2,
                        ),
                      ),
                    ),
                    const SizedBox(height: 6),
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
                      child: _Receipt(
                        l10n: l10n,
                        locale: locale,
                        outcome: outcome,
                        offering: offering,
                        slot: slot,
                        providerName: providerName,
                        serviceName: serviceName,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xl),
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
                      style: FilledButton.styleFrom(
                        minimumSize: const Size.fromHeight(48),
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(AppRadius.field),
                        ),
                      ),
                      child: Text(l10n.t('booking.viewBooking')),
                    ),
                    const SizedBox(height: AppSpacing.xs),
                    TextButton(
                      onPressed: () =>
                          Navigator.of(context).popUntil((route) => route.isFirst),
                      child: Text(l10n.t('booking.backHome')),
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      ),
    );
  }
}

/// What was booked, on a grid.
///
/// Two blocks with one rule between them: who and what on top, then the visit's own
/// facts, then the booking number on a rule of its own - the number is what he quotes on
/// the phone, so it is the loudest line in the card and it is set left to right even on
/// an Arabic screen, the way the number is written on paper.
class _Receipt extends StatelessWidget {
  const _Receipt({
    required this.l10n,
    required this.locale,
    required this.outcome,
    required this.offering,
    required this.slot,
    required this.providerName,
    required this.serviceName,
  });

  final L10n l10n;
  final String locale;
  final BookingOutcome outcome;
  final Offering offering;
  final Slot slot;
  final String providerName;
  final String serviceName;

  @override
  Widget build(BuildContext context) {
    final String reference = outcome.reference ?? '';

    return Container(
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: AppColors.background,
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
              color: AppColors.text,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            '$serviceName · $providerName',
            style: const TextStyle(fontSize: 12, color: AppColors.muted),
          ),
          const SizedBox(height: AppSpacing.md),
          const Divider(height: 1, thickness: 1, color: AppColors.surfaceAlt),
          const SizedBox(height: AppSpacing.md),
          _FactRow(
            label: l10n.t('booking.when'),
            value: formatDayTime(slot.startsAt, locale),
          ),
          const SizedBox(height: AppSpacing.xs),
          _FactRow(
            label: l10n.t('booking.duration'),
            value: l10n.t('clinics.minutes', <String, Object?>{
              'count': offering.durationMinutes,
            }),
          ),
          const SizedBox(height: AppSpacing.xs),
          _FactRow(
            label: l10n.t('booking.total'),
            value: formatMoney(offering.priceMinor, offering.currency, locale),
            valueColor: AppColors.primary,
            valueWeight: FontWeight.w700,
          ),
          const SizedBox(height: 2),
          Align(
            alignment: AlignmentDirectional.centerEnd,
            child: Text(
              l10n.t('booking.payAtClinicCash'),
              style: const TextStyle(fontSize: 11, color: AppColors.subtle),
            ),
          ),
          if (reference.isNotEmpty) ...<Widget>[
            const SizedBox(height: AppSpacing.md),
            const Divider(height: 1, thickness: 1, color: AppColors.surfaceAlt),
            const SizedBox(height: AppSpacing.md),
            Text(
              l10n.t('booking.reference'),
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
            const SizedBox(height: 4),
            Directionality(
              textDirection: TextDirection.ltr,
              child: Align(
                alignment: Alignment.centerRight,
                child: SelectableText(
                  reference,
                  style: const TextStyle(
                    fontSize: 20,
                    fontWeight: FontWeight.w700,
                    color: AppColors.text,
                    letterSpacing: 0.5,
                    fontFeatures: <FontFeature>[FontFeature.tabularFigures()],
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

/// One line of the card: the label quiet on one side, the fact on the other.
class _FactRow extends StatelessWidget {
  const _FactRow({
    required this.label,
    required this.value,
    this.valueColor = AppColors.text,
    this.valueWeight = FontWeight.w500,
  });

  final String label;
  final String value;
  final Color valueColor;
  final FontWeight valueWeight;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: <Widget>[
        Expanded(
          child: Text(
            label,
            style: const TextStyle(fontSize: 12, color: AppColors.muted),
          ),
        ),
        Text(
          value,
          style: TextStyle(
            fontSize: 14,
            fontWeight: valueWeight,
            color: valueColor,
          ),
        ),
      ],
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

  /// The mark's own size: big enough to anchor the screen rather than sit on it.
  static const double size = 104;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: size,
      height: size,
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
    final Animation<double> step = CurvedAnimation(
      parent: run,
      curve: Interval(from, to, curve: Curves.easeOutCubic),
    );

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
        Rect.fromCircle(center: center, radius: radius - 2),
        -1.5708,
        6.2832 * circle,
        false,
        Paint()
          ..color = AppColors.tealDark
          ..style = PaintingStyle.stroke
          ..strokeWidth = 3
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
          ..strokeWidth = 4
          ..strokeCap = StrokeCap.round
          ..strokeJoin = StrokeJoin.round,
      );
    }
  }

  @override
  bool shouldRepaint(_TickPainter old) => old.progress != progress;
}
