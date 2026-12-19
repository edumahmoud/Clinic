import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/doctor_avatar.dart';
import '../../marketplace/models/marketplace.dart';
import 'confirm_booking_page.dart';

/// Book one service in one screen: who gives it, and when they are free.
///
/// The doctors are cards across the top; the chosen doctor's days and times
/// open underneath, so choosing a person and a time never leaves this page.
/// One doctor means the page opens straight on their calendar.
class ServiceDoctorsPage extends StatefulWidget {
  const ServiceDoctorsPage({
    required this.serviceName,
    required this.providerName,
    required this.offerings,
    super.key,
  });

  final String serviceName;
  final String providerName;
  final List<Offering> offerings;

  @override
  State<ServiceDoctorsPage> createState() => _ServiceDoctorsPageState();
}

class _ServiceDoctorsPageState extends State<ServiceDoctorsPage> {
  bool _started = false;
  final Map<String, Availability> _availability = <String, Availability>{};
  final Set<String> _loading = <String>{};
  Offering? _selected;
  Slot? _slot;
  String? _day;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) {
      return;
    }
    _started = true;
    final sorted = <Offering>[...widget.offerings]
      ..sort((Offering a, Offering b) => a.priceMinor.compareTo(b.priceMinor));
    if (sorted.length == 1) {
      _selected = sorted.first;
    }
    for (final Offering offering in sorted) {
      _load(offering);
    }
  }

  Future<void> _load(Offering offering) async {
    setState(() => _loading.add(offering.id));
    try {
      final availability = await AppScope.of(context).marketplace
          .availability(offering.id);
      if (!mounted) {
        return;
      }
      setState(() {
        _availability[offering.id] = availability;
        _loading.remove(offering.id);
      });
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() => _loading.remove(offering.id));
    }
  }

  Map<String, List<Slot>> _byDay(Offering offering) {
    final grouped = <String, List<Slot>>{};
    for (final Slot slot
        in _availability[offering.id]?.slots ?? const <Slot>[]) {
      grouped.putIfAbsent(_dayKey(slot.startsAt), () => <Slot>[]).add(slot);
    }
    return grouped;
  }

  String _dayKey(DateTime value) =>
      '${value.year}-${value.month.toString().padLeft(2, '0')}-'
      '${value.day.toString().padLeft(2, '0')}';

  void _choose(Offering offering) {
    setState(() {
      _selected = _selected?.id == offering.id ? null : offering;
      _slot = null;
      _day = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final sorted = <Offering>[...widget.offerings]
      ..sort((Offering a, Offering b) => a.priceMinor.compareTo(b.priceMinor));

    return Scaffold(
      appBar: AppBar(title: Text(widget.serviceName)),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.lg,
            AppSpacing.xxxl,
          ),
          children: <Widget>[
            if (sorted.length > 1)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                child: Text(
                  l10n.t('booking.chooseDoctor'),
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                    color: AppColors.text,
                  ),
                ),
              ),
            for (final Offering offering in sorted)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.md),
                child: _DoctorCard(
                  offering: offering,
                  providerName: widget.providerName,
                  serviceName: widget.serviceName,
                  locale: locale,
                  selected: _selected?.id == offering.id,
                  loading: _loading.contains(offering.id),
                  availability: _availability[offering.id],
                  onTap: () => _choose(offering),
                ),
              ),
            if (_selected != null) ...<Widget>[
              const SizedBox(height: AppSpacing.sm),
              Text(l10n.t('booking.freeDays'), style: _sectionTitle),
              const SizedBox(height: AppSpacing.sm),
              _DayStrip(
                grouped: _byDay(_selected!),
                selected: _day,
                onSelect: (String day) => setState(() {
                  _day = day;
                  _slot = null;
                }),
              ),
              const SizedBox(height: AppSpacing.lg),
              _SlotGrid(
                slots: _byDay(_selected!)[_day] ?? const <Slot>[],
                selected: _slot,
                onSelect: (Slot slot) => setState(() => _slot = slot),
              ),
              const SizedBox(height: AppSpacing.lg),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: _slot == null
                      ? null
                      : () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => ConfirmBookingPage(
                              offering: _selected!,
                              slot: _slot!,
                              providerName: widget.providerName,
                              serviceName: widget.serviceName,
                            ),
                          ),
                        ),
                  child: Text(l10n.t('booking.continue')),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

const TextStyle _sectionTitle = TextStyle(
  fontSize: 14,
  fontWeight: FontWeight.w600,
  color: AppColors.text,
);

/// Everything a patient wants to know before choosing a doctor: the face, the
/// work, where, how long, how much, and the soonest free time.
class _DoctorCard extends StatelessWidget {
  const _DoctorCard({
    required this.offering,
    required this.providerName,
    required this.serviceName,
    required this.locale,
    required this.selected,
    required this.loading,
    required this.availability,
    required this.onTap,
  });

  final Offering offering;
  final String providerName;
  final String serviceName;
  final String locale;
  final bool selected;
  final bool loading;
  final Availability? availability;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final next = _nextSlot();

    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 200),
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            color: selected ? AppColors.primarySoft : AppColors.background,
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(
              color: selected ? AppColors.primary : AppColors.border,
              width: selected ? 1.4 : 1,
            ),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Row(
                children: <Widget>[
                  DoctorAvatar(
                    name: offering.doctorName ?? '',
                    id: offering.doctorProfileId,
                    gender: offering.doctorGender,
                    photoUrl: offering.doctorPhotoUrl,
                    size: 46,
                  ),
                  const SizedBox(width: AppSpacing.md),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          offering.doctorName ?? l10n.t('clinics.offering'),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.w700,
                            color: AppColors.text,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          <String>[
                            if ((offering.doctorSpecialty ?? '').isNotEmpty)
                              offering.doctorSpecialty!
                            else
                              serviceName,
                            if ((offering.branchName ?? '').isNotEmpty)
                              offering.branchName!,
                          ].join(' · '),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 12,
                            color: AppColors.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Text(
                    offering.priceMinor == 0
                        ? l10n.t('booking.free')
                        : formatMoney(
                            offering.priceMinor,
                            offering.currency,
                            locale,
                          ),
                    style: const TextStyle(
                      fontSize: 14,
                      fontWeight: FontWeight.w700,
                      color: AppColors.primary,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppSpacing.sm),
              Row(
                children: <Widget>[
                  const Icon(
                    Icons.schedule_outlined,
                    size: 15,
                    color: AppColors.muted,
                  ),
                  const SizedBox(width: 4),
                  Text(
                    l10n.t('clinics.minutes', <String, Object?>{
                      'count': offering.durationMinutes,
                    }),
                    style: const TextStyle(
                      fontSize: 12,
                      color: AppColors.muted,
                    ),
                  ),
                  const SizedBox(width: AppSpacing.md),
                  const Icon(
                    Icons.event_available_outlined,
                    size: 15,
                    color: AppColors.muted,
                  ),
                  const SizedBox(width: 4),
                  Expanded(
                    child: Text(
                      loading
                          ? l10n.t('common.loading')
                          : next == null
                          ? l10n.t('booking.noFreeTime')
                          : l10n.t('booking.nearest', <String, Object?>{
                              'when': formatDayTime(next.startsAt, locale),
                            }),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: AppColors.primaryDark,
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Slot? _nextSlot() {
    final slots = availability?.slots ?? const <Slot>[];
    if (slots.isEmpty) {
      return null;
    }
    final sorted = <Slot>[...slots]
      ..sort((Slot a, Slot b) => a.startsAt.compareTo(b.startsAt));
    return sorted.first;
  }
}

class _DayStrip extends StatelessWidget {
  const _DayStrip({
    required this.grouped,
    required this.selected,
    required this.onSelect,
  });

  final Map<String, List<Slot>> grouped;
  final String? selected;
  final ValueChanged<String> onSelect;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final today = DateTime.now();
    final first = DateTime(today.year, today.month, today.day);
    final keys = <String>[
      for (int i = 0; i < 14; i++)
        '${first.add(Duration(days: i)).year}-'
            '${first.add(Duration(days: i)).month.toString().padLeft(2, '0')}-'
            '${first.add(Duration(days: i)).day.toString().padLeft(2, '0')}',
    ];

    return SizedBox(
      height: 66,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        itemCount: keys.length,
        separatorBuilder: (_, __) => const SizedBox(width: AppSpacing.sm),
        itemBuilder: (BuildContext context, int index) {
          final key = keys[index];
          final slots = grouped[key] ?? const <Slot>[];
          final open = slots.isNotEmpty;
          final isSelected = key == selected;
          return Opacity(
            opacity: open ? 1 : 0.45,
            child: GestureDetector(
              onTap: open ? () => onSelect(key) : null,
              child: AnimatedContainer(
                duration: const Duration(milliseconds: 200),
                width: 74,
                alignment: Alignment.center,
                padding: const EdgeInsets.symmetric(
                  horizontal: AppSpacing.xs,
                  vertical: AppSpacing.xs,
                ),
                decoration: BoxDecoration(
                  color: isSelected ? AppColors.primary : AppColors.background,
                  borderRadius: BorderRadius.circular(AppRadius.field),
                  border: Border.all(
                    color: isSelected ? AppColors.primary : AppColors.border,
                  ),
                ),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: <Widget>[
                    Text(
                      formatStripDay(
                        DateTime.parse(key),
                        today,
                        locale,
                        todayLabel: l10n.t('common.today'),
                        tomorrowLabel: l10n.t('common.tomorrow'),
                      ),
                      textAlign: TextAlign.center,
                      maxLines: 2,
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                        height: 1.2,
                        color: isSelected ? Colors.white : AppColors.text,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      open ? '${slots.length}' : l10n.t('common.none'),
                      style: TextStyle(
                        fontSize: 11,
                        color: isSelected ? Colors.white70 : AppColors.muted,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
  }
}

class _SlotGrid extends StatelessWidget {
  const _SlotGrid({
    required this.slots,
    required this.selected,
    required this.onSelect,
  });

  final List<Slot> slots;
  final Slot? selected;
  final ValueChanged<Slot> onSelect;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    if (slots.isEmpty) {
      return Text(
        l10n.t('booking.pickDay'),
        style: const TextStyle(fontSize: 13, color: AppColors.muted),
      );
    }

    return Wrap(
      spacing: AppSpacing.sm,
      runSpacing: AppSpacing.sm,
      children: <Widget>[
        for (final Slot slot in slots)
          GestureDetector(
            onTap: () => onSelect(slot),
            child: Container(
              padding: const EdgeInsets.symmetric(
                horizontal: AppSpacing.lg,
                vertical: AppSpacing.md,
              ),
              decoration: BoxDecoration(
                color: selected?.id == slot.id
                    ? AppColors.primarySoft
                    : AppColors.background,
                borderRadius: BorderRadius.circular(AppRadius.field),
                border: Border.all(
                  color: selected?.id == slot.id
                      ? AppColors.primary
                      : AppColors.border,
                  width: selected?.id == slot.id ? 1.4 : 1,
                ),
              ),
              child: Text(
                formatTime(slot.startsAt, locale),
                style: TextStyle(
                  fontSize: 14,
                  fontWeight: FontWeight.w500,
                  color: selected?.id == slot.id
                      ? AppColors.primaryDark
                      : AppColors.text,
                ),
              ),
            ),
          ),
      ],
    );
  }
}
