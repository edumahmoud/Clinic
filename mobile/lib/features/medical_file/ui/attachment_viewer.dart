import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_pdfview/flutter_pdfview.dart';
import 'package:http/http.dart' as http;
import 'package:url_launcher/url_launcher.dart';

import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../appointments/models/appointment.dart';

/// One file on a clinical note, as the patient reads it: what it is, and a
/// picture of it when it is a picture.
///
/// The kind is the word above the name - «أشعة» or «تحليل» - because a file
/// called `IMG_2041.jpg` says nothing, and the thumbnail is there so an X-ray
/// is recognised before it is opened rather than after.
class AttachmentTile extends StatelessWidget {
  const AttachmentTile({super.key, required this.attachment});

  final MedicalRecordAttachment attachment;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final url = attachment.downloadUrl;

    return InkWell(
      borderRadius: BorderRadius.circular(AppRadius.card),
      onTap: url == null
          ? null
          : () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => AttachmentViewerPage(attachment: attachment),
              ),
            ),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 6, horizontal: 2),
        child: Row(
          children: <Widget>[
            _Thumbnail(attachment: attachment),
            const SizedBox(width: AppSpacing.md),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(
                    l10n.t(attachment.kindKey),
                    style: const TextStyle(fontSize: 11, color: AppColors.muted),
                  ),
                  const SizedBox(height: 1),
                  Text(
                    attachment.filename,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                  ),
                ],
              ),
            ),
            const Icon(Icons.chevron_left, size: 18, color: AppColors.muted),
          ],
        ),
      ),
    );
  }
}

/// The file's own first picture, or the mark of what it is.
class _Thumbnail extends StatelessWidget {
  const _Thumbnail({required this.attachment});

  final MedicalRecordAttachment attachment;

  @override
  Widget build(BuildContext context) {
    final url = attachment.downloadUrl;

    return ClipRRect(
      borderRadius: BorderRadius.circular(AppRadius.card),
      child: SizedBox(
        width: 44,
        height: 44,
        child: attachment.isImage && url != null
            ? Image.network(
                url,
                fit: BoxFit.cover,
                errorBuilder: (BuildContext context, Object error, StackTrace? stack) =>
                    _mark(attachment),
                loadingBuilder: (BuildContext context, Widget child, ImageChunkEvent? progress) =>
                    progress == null ? child : Container(color: AppColors.surfaceAlt),
              )
            : _mark(attachment),
      ),
    );
  }

  Widget _mark(MedicalRecordAttachment file) {
    final IconData icon = file.isPdf
        ? Icons.picture_as_pdf_outlined
        : file.kind == 'imaging'
        ? Icons.medical_information_outlined
        : file.kind == 'lab'
        ? Icons.science_outlined
        : Icons.insert_drive_file_outlined;

    return Container(
      color: AppColors.surfaceAlt,
      child: Icon(icon, size: 20, color: AppColors.muted),
    );
  }
}

/// The file itself, opened inside the app.
///
/// An X-ray or a photo is shown whole and can be pinched and dragged; a PDF is
/// shown page by page by the app itself, so a lab result is read where it was
/// opened instead of being handed to another application; anything else says what
/// it is and offers the file. A download action stays available whatever the type
/// is.
class AttachmentViewerPage extends StatelessWidget {
  const AttachmentViewerPage({super.key, required this.attachment});

  final MedicalRecordAttachment attachment;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final url = attachment.downloadUrl;

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.t(attachment.kindKey)),
        actions: <Widget>[
          if (url != null)
            IconButton(
              tooltip: l10n.t('medicalFile.download'),
              icon: const Icon(Icons.download_outlined),
              onPressed: () => launchUrl(
                Uri.parse(url),
                mode: LaunchMode.externalApplication,
              ),
            ),
        ],
      ),
      body: SafeArea(
        bottom: false,
        child: attachment.isImage && url != null
            ? InteractiveViewer(
                minScale: 1,
                maxScale: 6,
                child: Center(
                  child: Image.network(
                    url,
                    fit: BoxFit.contain,
                    loadingBuilder: (BuildContext context, Widget child, ImageChunkEvent? progress) =>
                        progress == null
                        ? child
                        : const Center(child: CircularProgressIndicator()),
                    errorBuilder: (BuildContext context, Object error, StackTrace? stack) =>
                        _explain(context, l10n.t('medicalFile.fileUnavailable')),
                  ),
                ),
              )
            : attachment.isPdf && url != null
            ? _PdfView(url: url, filename: attachment.filename)
            : _explain(context, l10n.t('medicalFile.fileUnavailable')),
      ),
    );
  }

  Widget _explain(BuildContext context, String sentence) {
    final l10n = L10n.of(context);
    final url = attachment.downloadUrl;

    return Center(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.xl),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Icon(
              attachment.isPdf ? Icons.picture_as_pdf_outlined : Icons.insert_drive_file_outlined,
              size: 40,
              color: AppColors.muted,
            ),
            const SizedBox(height: AppSpacing.md),
            Text(
              attachment.filename,
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 4),
            Text(
              sentence,
              textAlign: TextAlign.center,
              style: const TextStyle(fontSize: 12, color: AppColors.muted, height: 1.4),
            ),
            if (url != null) ...<Widget>[
              const SizedBox(height: AppSpacing.lg),
              FilledButton.icon(
                onPressed: () => launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication),
                icon: const Icon(Icons.download_outlined, size: 18),
                label: Text(l10n.t('medicalFile.download')),
              ),
            ],
          ],
        ),
      ),
    );
  }
}


/// A PDF, read inside the app.
///
/// The file is fetched once and shown page by page in the app's own viewer, so a
/// lab result or a report never sends the patient out to another application to
/// be read. A file that will not load says so and keeps the download beside it.
class _PdfView extends StatefulWidget {
  const _PdfView({required this.url, required this.filename});

  final String url;
  final String filename;

  @override
  State<_PdfView> createState() => _PdfViewState();
}

class _PdfViewState extends State<_PdfView> {
  String? _path;
  String? _failure;

  @override
  void initState() {
    super.initState();
    _fetch();
  }

  Future<void> _fetch() async {
    try {
      final response = await http.get(Uri.parse(widget.url));
      if (response.statusCode < 200 || response.statusCode >= 300) {
        throw HttpException('${response.statusCode}');
      }
      final safe = widget.filename.replaceAll(RegExp(r'[^A-Za-z0-9._-]'), '_');
      final file = File(
        '${Directory.systemTemp.path}/${safe.isEmpty ? 'document' : safe}.pdf',
      );
      await file.writeAsBytes(response.bodyBytes, flush: true);
      if (!mounted) return;
      setState(() => _path = file.path);
    } catch (_) {
      if (!mounted) return;
      setState(() => _failure = L10n.of(context).t('medicalFile.fileUnavailable'));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_failure != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.xl),
          child: Text(
            _failure!,
            textAlign: TextAlign.center,
            style: const TextStyle(fontSize: 12, color: AppColors.muted),
          ),
        ),
      );
    }

    if (_path == null) {
      return const Center(child: CircularProgressIndicator());
    }

    return PDFView(
      source: PdfSource.file(_path!),
      onError: (dynamic error) {
        if (!mounted) return;
        setState(
          () => _failure = L10n.of(context).t('medicalFile.fileUnavailable'),
        );
      },
    );
  }
}
