import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/links.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../../core/refresh.dart';
import '../data/appointment_view.dart';
import '../models/appointment.dart';
import 'medical_orders_list.dart';
import '../models/prescription.dart';

/// One visit's clinical note, on a page of its own.
///
/// The API returns the original plus every correction, so the page shows the
/// current text and says when it was amended. The files the doctor attached
/// sit under the note, each one a tap away from the phone's own viewer.
class MedicalRecordPage extends StatefulWidget {
  const MedicalRecordPage({
    required this.view,
    this.initial,
    this.initialAttachments,
    this.initialOrders,
    super.key,
  });

  final AppointmentView view;

  /// What the appointment screen already read, so opening the full note does
  /// not ask the API for the same thing twice.
  final MedicalRecord? initial;
  final List<MedicalRecordAttachment>? initialAttachments;
  final List<MedicalOrder>? initialOrders;

  @override
  State<MedicalRecordPage> createState() => _MedicalRecordPageState();
}

class _MedicalRecordPageState extends State<MedicalRecordPage>
    with AutoRefresh<MedicalRecordPage> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  MedicalRecord? _record;
  List<MedicalRecordAttachment> _attachments =
      const <MedicalRecordAttachment>[];
  List<MedicalOrder> _orders = const <MedicalOrder>[];
  Prescription? _prescription;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      if (widget.initial == null) {
        _load();
      } else {
        _record = widget.initial;
        _orders = widget.initialOrders ?? const <MedicalOrder>[];
        if (widget.initialAttachments == null || widget.initialOrders == null) {
          // The note came with the caller; the files and the orders may not.
          _loadAttachments();
        } else {
          _attachments = widget.initialAttachments!;
          _loading = false;
        }
      }
    }
  }

  @override
  Future<void> refreshQuietly() => _load(quiet: true);

  Future<void> _load({bool quiet = false}) async {
    if (!quiet) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    final scope = AppScope.of(context);
    try {
      final record = await scope.appointments.record(
        widget.view.appointment.id,
      );
      final attachments = record == null
          ? const <MedicalRecordAttachment>[]
          : await scope.appointments.attachments(
              widget.view.appointment.id,
            );
      final orders = await scope.appointments.orders(
        widget.view.appointment.id,
      );
      final prescription = await scope.appointments.prescription(
        widget.view.appointment.id,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _record = record;
        _attachments = attachments;
        _orders = orders;
        _prescription = prescription;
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

  Future<void> _loadAttachments() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final scope = AppScope.of(context);
      final attachments = await scope.appointments.attachments(
        widget.view.appointment.id,
      );
      final orders = await scope.appointments.orders(
        widget.view.appointment.id,
      );
      final prescription = await scope.appointments.prescription(
        widget.view.appointment.id,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _attachments = attachments;
        _orders = orders;
        _prescription = prescription;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _error = error;
        _loading = false;
      });
    }
  }

  /// The files in the order a visit produces them, so an X-ray is not buried
  /// under a lab result that happened to be uploaded first.
  List<List<MedicalRecordAttachment>> _byKind() {
    const order = <String>['imaging', 'lab', 'report', 'other'];
    return <List<MedicalRecordAttachment>>[
      for (final kind in order)
        _attachments.where((a) => a.kind == kind).toList(growable: false),
    ].where((group) => group.isNotEmpty).toList(growable: false);
  }

  Future<void> _open(MedicalRecordAttachment attachment) async {
    final l10n = L10n.of(context);
    final url = attachment.downloadUrl;
    final opened = url == null ? false : await openExternal(url);
    if (opened || !mounted) {
      return;
    }
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(l10n.t('record.openFailed'))),
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    final entry = _record?.current;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('record.title'))),
      body: SafeArea(
        child: _loading
            ? const LoadingView(rows: 2)
            : _error != null
            ? ErrorView(error: _error!, onRetry: _load)
            : entry == null
            ? EmptyView(
                title: l10n.t('appointments.noRecord'),
                body: l10n.t('appointments.noRecordBody'),
                icon: Icons.note_alt_outlined,
              )
            : ListView(
                padding: const EdgeInsets.all(AppSpacing.lg),
                children: <Widget>[
                  Text(
                    widget.view.doctorName ??
                        widget.view.providerName ??
                        l10n.t('record.doctor'),
                    style: const TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    formatDayTime(widget.view.appointment.startsAt, locale),
                    style: const TextStyle(
                      fontSize: 12,
                      color: AppColors.muted,
                    ),
                  ),
                  const SizedBox(height: AppSpacing.xl),
                  _Block(
                    title: l10n.t('record.diagnosis'),
                    body: entry.diagnosis?.trim().isNotEmpty ?? false
                        ? entry.diagnosis!
                        : '—',
                  ),
                  const SizedBox(height: AppSpacing.md),
                  _Block(
                    title: l10n.t('record.notes'),
                    body: entry.notes?.trim().isNotEmpty ?? false
                        ? entry.notes!
                        : '—',
                  ),
                  if ((_record?.corrections ?? 0) > 0) ...<Widget>[
                    const SizedBox(height: AppSpacing.md),
                    Text(
                      l10n.t('record.corrected', <String, Object?>{
                        'count': _record!.corrections,
                      }),
                      style: const TextStyle(
                        fontSize: 12,
                        color: AppColors.muted,
                      ),
                    ),
                  ],
                  if (_prescription != null) ...<Widget>[
                    const SizedBox(height: AppSpacing.xl),
                    Text(
                      l10n.t('record.prescription'),
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: AppColors.muted,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xs),
                    _PrescriptionCard(prescription: _prescription!),
                  ],
                  const SizedBox(height: AppSpacing.xl),
                  Text(
                    l10n.t('record.orders'),
                    style: const TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: AppColors.muted,
                    ),
                  ),
                  const SizedBox(height: AppSpacing.xs),
                  MedicalOrdersList(orders: _orders),
                  if (_attachments.isNotEmpty) ...<Widget>[
                    const SizedBox(height: AppSpacing.xl),
                    Text(
                      l10n.t('record.attachments'),
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: AppColors.muted,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xs),
                    for (final group in _byKind()) ...<Widget>[
                      Text(
                        l10n.t(group.first.kindKey),
                        style: const TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: AppColors.muted,
                        ),
                      ),
                      const SizedBox(height: AppSpacing.xs),
                      for (final attachment in group)
                        _AttachmentTile(
                          attachment: attachment,
                          locale: Localizations.localeOf(context).toString(),
                          onTap: () => _open(attachment),
                        ),
                    ],
                  ],
                ],
              ),
      ),
    );
  }
}

class _Block extends StatelessWidget {
  const _Block({required this.title, required this.body});

  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.card),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            title,
            style: const TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: AppColors.muted,
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          Text(body, style: const TextStyle(fontSize: 14, height: 1.6)),
        ],
      ),
    );
  }
}

/// One attached file, on the record's own page: a card the whole width, so the
/// file's name has room and the tap target is a comfortable one.
class _AttachmentTile extends StatelessWidget {
  const _AttachmentTile({
    required this.attachment,
    required this.locale,
    required this.onTap,
  });

  final MedicalRecordAttachment attachment;
  final String locale;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final icon = attachment.isImage
        ? Icons.image_outlined
        : attachment.isPdf
        ? Icons.picture_as_pdf_outlined
        : Icons.insert_drive_file_outlined;
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(AppRadius.card),
          child: Container(
            padding: const EdgeInsets.all(AppSpacing.md),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(AppRadius.card),
              border: Border.all(color: AppColors.border),
            ),
            child: Row(
              children: <Widget>[
                Icon(icon, size: 20, color: AppColors.primary),
                const SizedBox(width: AppSpacing.md),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Text(
                        attachment.filename,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontSize: 13.5),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        _size(l10n),
                        style: const TextStyle(
                          fontSize: 11.5,
                          color: AppColors.muted,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                const Icon(
                  Icons.download_rounded,
                  size: 20,
                  color: AppColors.subtle,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  String _size(L10n l10n) {
    if (attachment.byteSize <= 0) {
      return '';
    }
    final key = attachment.byteSize < 1024 * 1024
        ? 'record.sizeKb'
        : 'record.sizeMb';
    return l10n.t(key, <String, Object?>{
      'value': formatSize(attachment.byteSize, locale),
    });
  }
}

/// The prescription as the patient reads it: one card per drug, with the dose and the
/// instructions beside it, because a drug name alone is not a prescription.
class _PrescriptionCard extends StatelessWidget {
  const _PrescriptionCard({required this.prescription});

  final Prescription prescription;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.surfaceAlt,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          if (prescription.doctorName != null)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.xs),
              child: Text(
                prescription.doctorName!,
                style: const TextStyle(fontSize: 12, color: AppColors.muted),
              ),
            ),
          for (final line in prescription.lines) ...<Widget>[
            Text(
              line.drugName,
              style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
            ),
            if (<String?>[
              line.dose,
              line.frequency,
              line.duration,
              line.quantity,
            ].any((one) => one != null))
              Padding(
                padding: const EdgeInsets.only(top: 2, bottom: AppSpacing.sm),
                child: Text(
                  <String?>[
                    line.dose,
                    line.frequency,
                    line.duration,
                    line.quantity,
                  ].whereType<String>().join(' · '),
                  style: const TextStyle(fontSize: 12, color: AppColors.muted),
                ),
              ),
            if (line.instructions != null)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpacing.sm),
                child: Text(
                  line.instructions!,
                  style: const TextStyle(fontSize: 12, height: 1.4),
                ),
              ),
          ],
          if (prescription.instructions != null)
            Padding(
              padding: const EdgeInsets.only(top: AppSpacing.xs),
              child: Text(
                prescription.instructions!,
                style: const TextStyle(fontSize: 12, height: 1.4),
              ),
            ),
          if (prescription.lines.isEmpty)
            Text(
              l10n.t('record.prescriptionEmpty'),
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
        ],
      ),
    );
  }
}
