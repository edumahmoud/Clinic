import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/text.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/refresh.dart';
import '../../booking/ui/service_doctors_page.dart';
import '../../booking/ui/slot_picker_page.dart';
import '../../marketplace/models/marketplace.dart';
import '../data/appointment_view.dart';
import '../data/visit_state.dart';
import '../models/appointment.dart';
import 'appointment_card.dart';
import 'medical_record_section.dart';

/// One booking, with the two things a patient can do to a live one.
class BookingDetailsPage extends StatefulWidget {
  const BookingDetailsPage({required this.appointmentId, super.key});

  final String appointmentId;

  @override
  State<BookingDetailsPage> createState() => _BookingDetailsPageState();
}

class _BookingDetailsPageState extends State<BookingDetailsPage>
    with AutoRefresh<BookingDetailsPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  AppointmentView? _view;
  Offering? _offering;
  ClinicCatalogue? _catalogue;
  PaymentObligation? _obligation;
  String? _planItemName;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  @override
  Future<void> refreshQuietly() => _load(quiet: true);

  /// The one screen where another person moves the data while the patient
  /// watches: the desk checks them in, the doctor starts and finishes the
  /// visit. One minute, and only while this page is on top and in front.
  @override
  Duration? get pollEvery => const Duration(seconds: 60);

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    final scope = AppScope.of(context);
    try {
      final appointment = await scope.appointments.show(widget.appointmentId);
      final view = await AppointmentPresenter(
        scope.marketplace,
        Localizations.localeOf(context).languageCode,
      ).resolve(appointment);
      Offering? offering;
      ClinicCatalogue? catalogue;
      try {
        catalogue = (await scope.marketplace.catalogue(
          appointment.providerId,
        )).value;
        for (final candidate in catalogue.offerings) {
          if (candidate.id == appointment.offeringId) {
            offering = candidate;
            break;
          }
        }
      } catch (_) {
        // The reschedule button stays hidden when the offering cannot be read.
      }
      // What the centre recorded about the money, when it recorded anything.
      PaymentObligation? obligation;
      try {
        obligation = await scope.appointments.obligation(
          widget.appointmentId,
        );
      } catch (_) {
        // The booking's own price still stands; the money block stays off.
      }
      // When the money belongs to a plan item, the patient should see which
      // item: the amount alone would look like the visit's own price.
      String? planItemName;
      final String? planItemId = obligation?.planItemId;
      if (planItemId != null && planItemId.isNotEmpty) {
        try {
          final language = Localizations.localeOf(context).languageCode;
          final plans = await scope.appointments.treatmentPlans();
          for (final TreatmentPlan plan in plans) {
            for (final TreatmentPlanItem item in plan.items) {
              if (item.id == planItemId) {
                planItemName = item.name(language);
                break;
              }
            }
            if (planItemName != null) {
              break;
            }
          }
        } catch (_) {
          // Without the plan the money still shows; only the name is missing.
        }
      }
      if (!mounted) {
        return;
      }
      setState(() {
        _view = view;
        _offering = offering;
        _catalogue = catalogue;
        _obligation = obligation;
        _planItemName = planItemName;
        _loading = false;
      });
    } catch (error) {
      if (quiet) {
        return;
      }
      if (!mounted) {
        return;
      }
      setState(() {
        _error = error;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.t('appointments.details')),
        // Back leaves the booking flow instead of walking through the steps
        // that led here: the day, the doctor, the confirmation. A patient who
        // is done with a booking does not want to see them again.
        leading: IconButton(
          icon: const Icon(Icons.arrow_back),
          onPressed: _leave,
        ),
      ),
      body: SafeArea(
        child: _loading
            ? const LoadingView(rows: 3)
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : _buildDetails(l10n),
      ),
    );
  }

  /// Home, with the booking steps behind it dropped.
  void _leave() {
    Navigator.of(context).popUntil((Route<dynamic> route) => route.isFirst);
  }

  Widget _buildDetails(L10n l10n) {
    final view = _view!;
    final appointment = view.appointment;
    final locale = Localizations.localeOf(context).languageCode;

    return ListView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      children: <Widget>[
        AppointmentCard(view: view),
        // A booking the reception moved, and what happens if nobody turns up:
        // the patient reads the rule here, not on the phone at the door.
        if (appointment.status == 'rescheduled') ...<Widget>[
          const SizedBox(height: AppSpacing.md),
          _Notice(
            icon: Icons.update_rounded,
            title: l10n.t('appointments.movedTo', <String, Object?>{
              'time': formatTime(
                appointment.rescheduledTo ?? appointment.startsAt,
                locale,
              ),
            }),
            // The receptionist's own words, never the internal reference the
            // API sometimes carries in the same field.
            body: patientNote(appointment.reason) == null
                ? null
                : l10n.t('appointments.movedReason', <String, Object?>{
                    'reason': patientNote(appointment.reason)!,
                  }),
          ),
          const SizedBox(height: AppSpacing.sm),
          _Notice(
            icon: Icons.timer_outlined,
            title: l10n.t('appointments.graceNote', <String, Object?>{
              'minutes': appointment.graceMinutes!,
            }),
            tone: AppColors.caution,
            background: AppColors.cautionSoft,
            border: AppColors.cautionBorder,
          ),
        ],
        if (appointment.status == 'no_show') ...<Widget>[
          const SizedBox(height: AppSpacing.md),
          _Notice(
            icon: Icons.event_busy_outlined,
            title: l10n.t('appointments.noShowTitle'),
            body: l10n.t('appointments.noShowBody', <String, Object?>{
              'minutes': appointment.graceMinutes ?? 0,
            }),
            tone: AppColors.danger,
            background: AppColors.dangerSoft,
            border: AppColors.danger,
          ),
        ],
        const SizedBox(height: AppSpacing.lg),
        Container(
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Column(
            children: <Widget>[
              _Row(
                label: l10n.t('appointments.status'),
                value: l10n.status(visitStateCode(appointment)),
              ),
              if (view.serviceName != null)
                _Row(
                  label: l10n.t('clinics.offering'),
                  value: view.serviceName!,
                ),
              if (view.providerName != null)
                _Row(
                  label: l10n.t('clinics.title'),
                  value: l10n.centreName(view.providerName),
                ),
              if (view.branchName != null)
                _Row(label: l10n.t('clinics.branch'), value: view.branchName!),
              _Row(
                label: l10n.t('appointments.duration'),
                value: l10n.t('clinics.minutes', <String, Object?>{
                  'count': appointment.durationMinutes,
                }),
              ),
              // The money the centre recorded wins over the booking's own
              // price: it is the one that knows what was asked for and what
              // was taken.
              if (_obligation != null) ...<Widget>[
                // The ledger's own three numbers. A voided obligation has no
                // figures on it at all: there is nothing to owe.
                if (_obligation!.isVoid)
                  _Row(
                    label: l10n.t('payment.state'),
                    value: l10n.t('payment.void'),
                  )
                else ...<Widget>[
                  _Row(
                    label: l10n.t('payment.required'),
                    value: formatMoney(
                      _obligation!.amountMinor,
                      _obligation!.currency,
                      locale,
                    ),
                  ),
                  _Row(
                    label: l10n.t('payment.paid'),
                    value: formatMoney(
                      _obligation!.paidMinor,
                      _obligation!.currency,
                      locale,
                    ),
                  ),
                  _Row(
                    label: l10n.t('payment.remaining'),
                    value: formatMoney(
                      _obligation!.remainingMinor,
                      _obligation!.currency,
                      locale,
                    ),
                  ),
                  if ((_planItemName ?? '').isNotEmpty)
                    _Row(
                      label: l10n.t('payment.planItem'),
                      value: _planItemName!,
                    ),
                ],
              ] else
                _Row(
                  label: l10n.t('appointments.price'),
                  value: switch (paymentToneOf(appointment.paymentStatus)) {
                    PaymentTone.voided => l10n.t('payment.void'),
                    PaymentTone.paid => l10n.t('payment.paid'),
                    PaymentTone.refunded => l10n.t('payment.refunded'),
                    PaymentTone.amount => appointment.priceMinor == null
                        ? l10n.t('booking.priceLater')
                        : formatMoney(
                            appointment.priceMinor!,
                            appointment.currency,
                            locale,
                          ),
                  },
                ),
              if (appointment.bookingReference != null)
                _Row(
                  label: l10n.t('booking.reference'),
                  value: appointment.bookingReference!,
                ),
            ],
          ),
        ),
        // The doctor could not keep the visit: the patient reads why, that
        // nothing is owed, and the two ways to another time.
        if (appointment.isDoctorApology) ...<Widget>[
          const SizedBox(height: AppSpacing.md),
          _Notice(
            icon: Icons.event_busy_outlined,
            title: l10n.t('appointments.apologyTitle'),
            body: appointment.cancelNote(
              Localizations.localeOf(context).languageCode,
            ),
            tone: AppColors.caution,
            background: AppColors.cautionSoft,
            border: AppColors.cautionBorder,
          ),
          if (appointment.nothingDue) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            _Notice(
              icon: Icons.payments_outlined,
              title: l10n.t('appointments.nothingDue'),
              tone: AppColors.tealDark,
              background: AppColors.primarySoft,
              border: AppColors.border,
            ),
          ],
          // Two ways to another time, both through the flow that already
          // works: the same doctor's own calendar for this service, and the
          // other doctors who give it. A button is only drawn when the answer
          // behind it exists, so neither one leads to an empty screen.
          if (_offering != null) ...<Widget>[
            const SizedBox(height: AppSpacing.md),
            OutlinedButton(
              onPressed: () => _openSameDoctor(view),
              child: Text(l10n.t('appointments.nearestSameDoctor')),
            ),
          ],
          if (_siblings.isNotEmpty) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            OutlinedButton(
              onPressed: () => _openOtherDoctor(view),
              child: Text(l10n.t('appointments.nearestOtherDoctor')),
            ),
          ],
        ],
        // The visit happened, so the doctor's note belongs here: what he
        // found, what he wrote, and the files he attached.
        if (appointment.isFinished) ...<Widget>[
          const SizedBox(height: AppSpacing.lg),
          MedicalRecordSection(view: view),
        ],
        if (_obligation != null &&
            !_obligation!.isVoid &&
            _obligation!.remainingMinor == 0) ...<Widget>[
          const SizedBox(height: AppSpacing.md),
          _Notice(
            icon: Icons.verified_outlined,
            title: l10n.t('payment.settled'),
            tone: AppColors.tealDark,
            background: AppColors.primarySoft,
            border: AppColors.border,
          ),
        ],
        const SizedBox(height: AppSpacing.lg),
        // The actions, in the order a patient reads them: the way home is the
        // primary one, changing the visit sits under it, and the one that ends
        // the booking is a red word with no box around it.
        //
        // A booking that was moved has one thing to do — go to the new one — so
        // that takes the primary style and home drops to secondary.
        if ((appointment.replacedById ?? '').isNotEmpty) ...<Widget>[
          FilledButton(
            onPressed: () => Navigator.of(context).pushReplacement(
              MaterialPageRoute<void>(
                builder: (_) => BookingDetailsPage(
                  appointmentId: appointment.replacedById!,
                ),
              ),
            ),
            child: Text(l10n.t('appointments.goToNew')),
          ),
          const SizedBox(height: AppSpacing.sm),
          OutlinedButton(
            onPressed: _leave,
            child: Text(l10n.t('booking.backHome')),
          ),
        ] else ...<Widget>[
          FilledButton(
            onPressed: _leave,
            child: Text(l10n.t('booking.backHome')),
          ),
          if (appointment.canChangeOrCancel) ...<Widget>[
            const SizedBox(height: AppSpacing.sm),
            OutlinedButton(
              onPressed: () async {
                if (_offering == null) {
                  return;
                }
                final changed = await Navigator.of(context).push<bool>(
                  MaterialPageRoute<bool>(
                    builder: (_) => SlotPickerPage(
                      offering: _offering!,
                      providerName: view.providerName ?? '',
                      serviceName:
                          view.serviceName ?? l10n.t('clinics.offering'),
                      rescheduleFor: appointment,
                    ),
                  ),
                );
                if (changed == true) {
                  await _load();
                }
              },
              child: Text(l10n.t('appointments.rescheduleTitle')),
            ),
            const SizedBox(height: AppSpacing.xs),
            TextButton(
              onPressed: _cancel,
              style: TextButton.styleFrom(
                foregroundColor: AppColors.danger,
              ),
              child: Text(l10n.t('appointments.cancel')),
            ),
          ],
        ],
      ],
    );
  }

  /// The other offerings of this visit's own service, given by someone else.
  ///
  /// "Another doctor" means another doctor for the same treatment, which is
  /// what the patient lost when this one apologised: the catalogue already on
  /// the phone says who they are, so no extra request is made for it.
  List<Offering> get _siblings {
    final catalogue = _catalogue;
    final offering = _offering;
    if (catalogue == null || offering == null) {
      return const <Offering>[];
    }
    return catalogue.offerings
        .where(
          (Offering candidate) =>
              candidate.serviceId == offering.serviceId &&
              candidate.doctorProfileId != offering.doctorProfileId,
        )
        .toList(growable: false);
  }

  /// The same doctor's calendar for this service: the picker the reschedule
  /// button already uses, so a new time is chosen and booked the same way.
  Future<void> _openSameDoctor(AppointmentView view) async {
    final offering = _offering;
    if (offering == null) {
      return;
    }
    final l10n = L10n.of(context);
    final bool? changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => SlotPickerPage(
          offering: offering,
          providerName: view.providerName ?? '',
          serviceName: view.serviceName ?? l10n.t('clinics.offering'),
          rescheduleFor: view.appointment,
        ),
      ),
    );
    if (changed == true && mounted) {
      await _load();
    }
  }

  /// The same service with the other doctors who give it, from the catalogue
  /// the app already holds: choosing one opens their days and times.
  Future<void> _openOtherDoctor(AppointmentView view) async {
    final l10n = L10n.of(context);
    final List<Offering> siblings = _siblings;
    if (siblings.isEmpty) {
      return;
    }
    final bool? changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => ServiceDoctorsPage(
          serviceName: view.serviceName ?? l10n.t('clinics.offering'),
          providerName: view.providerName ?? '',
          offerings: siblings,
        ),
      ),
    );
    if (changed == true && mounted) {
      await _load();
    }
  }

  Future<void> _cancel() async {
    final l10n = L10n.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (BuildContext dialogContext) => AlertDialog(
        title: Text(l10n.t('appointments.cancelConfirm')),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text(l10n.t('appointments.keep')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            style: TextButton.styleFrom(foregroundColor: AppColors.danger),
            child: Text(l10n.t('appointments.cancelYes')),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) {
      return;
    }

    try {
      await AppScope.of(context).appointments.cancel(widget.appointmentId);
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(l10n.t('appointments.cancelled'))));
      await _load();
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      final l10n = L10n.of(context);
      // The API refuses a cancellation inside its window with a 422 and a reason;
      // the patient is told the rule, not the reason code.
      // The deadline is the API's, not the app's: it is shown when it was
      // sent, and the rule without a time when it was not.
      final deadline = _view?.appointment.cancelDeadline;
      final message = !error.isValidation
          ? error.message
          : deadline == null
          ? '${l10n.t('appointments.cancelRefused')} ${l10n.t('appointments.cancelWindow')}'
          : '${l10n.t('appointments.cancelRefused')} ${l10n.t('appointments.cancelWindowAt', <String, Object?>{'time': formatDayTime(deadline, Localizations.localeOf(context).languageCode)})}';
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(message)));
    }
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
      child: Row(
        children: <Widget>[
          SizedBox(
            width: 110,
            child: Text(
              label,
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
          ),
          Expanded(
            child: Text(
              value,
              style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w500),
            ),
          ),
        ],
      ),
    );
  }
}

/// One statement of a rule, on a soft ground: the reason, and what follows it.
class _Notice extends StatelessWidget {
  const _Notice({
    required this.icon,
    required this.title,
    this.body,
    this.tone = AppColors.text,
    this.background = AppColors.surfaceAlt,
    this.border = AppColors.border,
  });

  final IconData icon;
  final String title;
  final String? body;
  final Color tone;
  final Color background;
  final Color border;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(AppRadius.field),
        border: Border.all(color: border),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Icon(icon, size: 18, color: tone),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  title,
                  style: TextStyle(
                    fontSize: 13,
                    height: 1.5,
                    fontWeight: FontWeight.w600,
                    color: tone,
                  ),
                ),
                if (body != null) ...<Widget>[
                  const SizedBox(height: 2),
                  Text(
                    body!,
                    style: const TextStyle(
                      fontSize: 12.5,
                      height: 1.5,
                      color: AppColors.muted,
                    ),
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
