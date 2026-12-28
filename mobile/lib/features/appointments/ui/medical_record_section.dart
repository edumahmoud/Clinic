import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/errors.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/links.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../data/appointment_view.dart';
import '../models/appointment.dart';
import 'medical_orders_list.dart';
import 'medical_record_page.dart';

/// One visit's clinical note, inside the appointment it belongs to.
///
/// The API keeps a note per appointment, so the section is the visit's own:
/// what the doctor found, what he wrote, and the files he attached. A visit
/// with no note yet says so plainly instead of showing an empty card.
class MedicalRecordSection extends StatefulWidget {
  const MedicalRecordSection({required this.view, super.key});

  final AppointmentView view;

  @override
  State<MedicalRecordSection> createState() => _MedicalRecordSectionState();
}

class _MedicalRecordSectionState extends State<MedicalRecordSection> {
  bool _started = false;
  bool _loading = true;
  Object? _error;
  MedicalRecord? _record;
  List<MedicalRecordAttachment> _attachments =
      const <MedicalRecordAttachment>[];
  List<MedicalOrder> _orders = const <MedicalOrder>[];

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    final scope = AppScope.of(context);
    try {
      final record = await scope.appointments.record(
        widget.view.appointment.id,
      );
      // The files only exist once the note does; asking for them before that
      // is a request the API would refuse.
      final attachments = record == null
          ? const <MedicalRecordAttachment>[]
          : await scope.appointments.attachments(
              widget.view.appointment.id,
            );
      // What the doctor ordered belongs to the visit, not to the note, so it
      // is asked for whether the note is written yet or not.
      final orders = await scope.appointments.orders(
        widget.view.appointment.id,
      );
      if (!mounted) {
        return;
      }
      setState(() {
        _record = record;
        _attachments = attachments;
        _orders = orders;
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

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              const Icon(
                Icons.note_alt_outlined,
                size: 18,
                color: AppColors.muted,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  l10n.t('record.section'),
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.md),
          if (_loading)
            const _Skeleton()
          else if (_error != null)
            _Failed(error: _error!, onRetry: _load)
          else if (entry == null)
            Text(
              l10n.t('appointments.noRecord'),
              style: const TextStyle(
                fontSize: 13,
                color: AppColors.muted,
                height: 1.5,
              ),
            )
          else ...<Widget>[
            Text(
              <String>[
                widget.view.doctorName ?? widget.view.providerName ?? '',
                formatDay(widget.view.appointment.startsAt, locale),
              ].where((String part) => part.trim().isNotEmpty).join(' · '),
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
            const SizedBox(height: AppSpacing.md),
            _Block(
              title: l10n.t('record.diagnosis'),
              body: _orDash(entry.diagnosis),
            ),
            const SizedBox(height: AppSpacing.sm),
            _Block(
              title: l10n.t('record.notes'),
              body: _orDash(entry.notes),
            ),
            if ((_record?.corrections ?? 0) > 0) ...<Widget>[
              const SizedBox(height: AppSpacing.sm),
              Text(
                l10n.t('record.corrected', <String, Object?>{
                  'count': _record!.corrections,
                }),
                style: const TextStyle(fontSize: 12, color: AppColors.muted),
              ),
            ],
            if (_orders.isNotEmpty) ...<Widget>[
              const SizedBox(height: AppSpacing.md),
              Text(
                l10n.t('record.orders'),
                style: const TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: AppColors.muted,
                ),
              ),
              const SizedBox(height: AppSpacing.xs),
              MedicalOrdersList(orders: _orders, dense: true),
            ],
            if (_attachments.isNotEmpty) ...<Widget>[
              const SizedBox(height: AppSpacing.md),
              Text(
                l10n.t('record.attachments'),
                style: const TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: AppColors.muted,
                ),
              ),
              const SizedBox(height: AppSpacing.xs),
              for (final attachment in _attachments)
                _AttachmentRow(
                  attachment: attachment,
                  locale: Localizations.localeOf(context).toString(),
                  onTap: () => _open(attachment),
                ),
            ],
            const SizedBox(height: AppSpacing.xs),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(
                onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => MedicalRecordPage(
                      view: widget.view,
                      initial: _record,
                      initialAttachments: _attachments,
                      initialOrders: _orders,
                    ),
                  ),
                ),
                style: TextButton.styleFrom(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 0,
                    vertical: AppSpacing.sm,
                  ),
                  minimumSize: Size.zero,
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
                child: Text(l10n.t('record.openFull')),
              ),
            ),
          ],
        ],
      ),
    );
  }

  String _orDash(String? value) {
    final text = (value ?? '').trim();
    return text.isEmpty ? '—' : text;
  }
}

/// A quiet pair of bars where the note will be.
class _Skeleton extends StatelessWidget {
  const _Skeleton();

  @override
  Widget build(BuildContext context) {
    Widget bar(double widthFactor) => FractionallySizedBox(
      alignment: AlignmentDirectional.centerStart,
      widthFactor: widthFactor,
      child: Container(
        height: 12,
        decoration: BoxDecoration(
          color: AppColors.surfaceAlt,
          borderRadius: BorderRadius.circular(6),
        ),
      ),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        bar(0.9),
        const SizedBox(height: AppSpacing.sm),
        bar(0.6),
      ],
    );
  }
}

/// The note could not be read, and the reason is the app's own sentence.
class _Failed extends StatelessWidget {
  const _Failed({required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final offline = error is ApiException && (error as ApiException).isNetwork;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Text(
          offline ? l10n.t('common.offlineBody') : describeFailure(context, error),
          style: const TextStyle(
            fontSize: 13,
            color: AppColors.muted,
            height: 1.5,
          ),
        ),
        const SizedBox(height: AppSpacing.xs),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: TextButton(
            onPressed: onRetry,
            style: TextButton.styleFrom(
              padding: const EdgeInsets.symmetric(
                horizontal: 0,
                vertical: AppSpacing.sm,
              ),
              minimumSize: Size.zero,
              tapTargetSize: MaterialTapTargetSize.shrinkWrap,
            ),
            child: Text(l10n.t('common.retry')),
          ),
        ),
      ],
    );
  }
}

class _Block extends StatelessWidget {
  const _Block({required this.title, required this.body});

  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return Column(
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
        const SizedBox(height: 2),
        Text(body, style: const TextStyle(fontSize: 14, height: 1.6)),
      ],
    );
  }
}

/// One attached file: what it is, how big, and a tap that hands it to the
/// phone.
class _AttachmentRow extends StatelessWidget {
  const _AttachmentRow({
    required this.attachment,
    required this.locale,
    required this.onTap,
  });

  final MedicalRecordAttachment attachment;
  final String locale;
  final VoidCallback onTap;

  String _size(L10n l10n, String locale) {
    if (attachment.byteSize <= 0) {
      return '';
    }
    final key = attachment.byteSize < 1024 * 1024
        ? 'record.sizeKb'
        : 'record.sizeMb';
    // The full locale, not just the language: it is what gives Arabic its own
    // decimal separator.
    return l10n.t(key, <String, Object?>{
      'value': formatSize(attachment.byteSize, locale),
    });
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final icon = attachment.isImage
        ? Icons.image_outlined
        : attachment.isPdf
        ? Icons.picture_as_pdf_outlined
        : Icons.insert_drive_file_outlined;
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.field),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
          child: Row(
            children: <Widget>[
              Icon(icon, size: 18, color: AppColors.primary),
              const SizedBox(width: AppSpacing.sm),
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
                    // What the file is, in the patient's words, under its name.
                    Text(
                      l10n.t(attachment.kindKey),
                      style: const TextStyle(
                        fontSize: 10.5,
                        color: AppColors.subtle,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Text(
                _size(l10n, locale),
                style: const TextStyle(fontSize: 11.5, color: AppColors.muted),
              ),
              const SizedBox(width: AppSpacing.sm),
              const Icon(
                Icons.download_rounded,
                size: 18,
                color: AppColors.subtle,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
