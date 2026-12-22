import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/format.dart';
import '../../../core/links.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/time.dart';
import '../../../core/widgets/state_views.dart';
import '../models/appointment.dart';

/// The patient's own longitudinal medical file. Patient access is mobile-only.
class PatientMedicalFilePage extends StatefulWidget {
  const PatientMedicalFilePage({super.key});

  @override
  State<PatientMedicalFilePage> createState() => _PatientMedicalFilePageState();
}

class _PatientMedicalFilePageState extends State<PatientMedicalFilePage> {
  bool _started = false;
  bool _loading = true;
  bool _saving = false;
  bool _consentBusy = false;
  Object? _error;
  Map<String, dynamic> _file = <String, dynamic>{};
  List<Map<String, dynamic>> _consents = <Map<String, dynamic>>[];
  Map<String, dynamic>? _consentPreview;
  final _blood = TextEditingController();
  final _conditions = TextEditingController();
  final _allergies = TextEditingController();
  final _medications = TextEditingController();
  final _contactName = TextEditingController();
  final _contactPhone = TextEditingController();
  final _contactRelation = TextEditingController();
  final _providerCode = TextEditingController();
  final _doctorLicense = TextEditingController();
  final _consentPurpose = TextEditingController(text: 'continuity_of_care');
  final Map<String, Future<List<MedicalRecordAttachment>>> _attachmentLoads = <String, Future<List<MedicalRecordAttachment>>>{};

  bool get _english => Localizations.localeOf(context).languageCode == 'en';
  String _text(Object? value) => value == null ? '' : '$value';
  String _lines(Object? value) => value is List ? value.map((item) => '$item').join('\n') : '';
  List<String> _split(String value) => value.split('\n').map((item) => item.trim()).where((item) => item.isNotEmpty).toList(growable: false);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  @override
  void dispose() {
    _blood.dispose();
    _conditions.dispose();
    _allergies.dispose();
    _medications.dispose();
    _contactName.dispose();
    _contactPhone.dispose();
    _contactRelation.dispose();
    _providerCode.dispose();
    _doctorLicense.dispose();
    _consentPurpose.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final repository = AppScope.of(context).appointments;
      final data = await repository.medicalFile();
      final profile = data['profile'] is Map ? Map<String, dynamic>.from(data['profile'] as Map<dynamic, dynamic>) : <String, dynamic>{};
      List<Map<String, dynamic>> consents = <Map<String, dynamic>>[];
      try {
        consents = await repository.medicalFileConsents();
      } catch (_) {
        // The clinical file remains readable if the separate consent list cannot load.
      }
      if (!mounted) return;
      setState(() {
        _file = data;
        _consents = consents;
        _blood.text = _text(profile['blood_group']);
        _conditions.text = _lines(profile['chronic_conditions']);
        _allergies.text = _lines(profile['allergies']);
        _medications.text = _lines(profile['current_medications']);
        _contactName.text = _text(profile['emergency_contact_name']);
        _contactPhone.text = _text(profile['emergency_contact_phone']);
        _contactRelation.text = _text(profile['emergency_contact_relationship']);
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error;
        _loading = false;
      });
    }
  }

  Future<void> _save() async {
    setState(() => _saving = true);
    try {
      await AppScope.of(context).appointments.updateMedicalProfile(<String, dynamic>{
        'blood_group': _blood.text.trim().isEmpty ? null : _blood.text.trim(),
        'chronic_conditions': _split(_conditions.text),
        'allergies': _split(_allergies.text),
        'current_medications': _split(_medications.text),
        'emergency_contact_name': _contactName.text.trim().isEmpty ? null : _contactName.text.trim(),
        'emergency_contact_phone': _contactPhone.text.trim().isEmpty ? null : _contactPhone.text.trim(),
        'emergency_contact_relationship': _contactRelation.text.trim().isEmpty ? null : _contactRelation.text.trim(),
      });
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(_english ? 'Medical profile saved' : 'تم حفظ البيانات الطبية')));
      await _load();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(_english ? 'Could not save: $error' : 'تعذر الحفظ: $error')));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _previewConsent() async {
    final providerCode = _providerCode.text.trim();
    final doctorLicense = _doctorLicense.text.trim();
    if (providerCode.isEmpty || doctorLicense.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(_english ? 'Enter the centre code and doctor licence.' : 'أدخل كود المركز ورقم ترخيص الطبيب.')),
      );
      return;
    }
    setState(() {
      _consentBusy = true;
      _consentPreview = null;
    });
    try {
      final preview = await AppScope.of(context).appointments.previewMedicalFileConsent(
        providerCode: providerCode,
        doctorLicense: doctorLicense,
      );
      if (!mounted) return;
      setState(() => _consentPreview = preview);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(_english ? 'Doctor could not be verified: $error' : 'تعذر التحقق من الطبيب: $error')),
      );
    } finally {
      if (mounted) setState(() => _consentBusy = false);
    }
  }

  Future<void> _grantConsent() async {
    final preview = _consentPreview;
    final purpose = _consentPurpose.text.trim();
    if (preview == null || purpose.isEmpty) return;
    setState(() => _consentBusy = true);
    try {
      await AppScope.of(context).appointments.grantMedicalFileConsent(
        providerId: _text(preview['provider_id']),
        doctorUserId: _text(preview['doctor_user_id']),
        purpose: purpose,
      );
      final consents = await AppScope.of(context).appointments.medicalFileConsents();
      if (!mounted) return;
      setState(() {
        _consents = consents;
        _consentPreview = null;
        _providerCode.clear();
        _doctorLicense.clear();
      });
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(_english ? 'Access granted to this doctor.' : 'تمت الموافقة لهذا الطبيب.')),
      );
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(_english ? 'Could not grant access: $error' : 'تعذر منح الموافقة: $error')),
      );
    } finally {
      if (mounted) setState(() => _consentBusy = false);
    }
  }

  Future<void> _revokeConsent(String consentId) async {
    setState(() => _consentBusy = true);
    try {
      await AppScope.of(context).appointments.revokeMedicalFileConsent(consentId);
      final consents = await AppScope.of(context).appointments.medicalFileConsents();
      if (!mounted) return;
      setState(() => _consents = consents);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(_english ? 'Access revoked.' : 'تم سحب الموافقة.')),
      );
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(_english ? 'Could not revoke access: $error' : 'تعذر سحب الموافقة: $error')),
      );
    } finally {
      if (mounted) setState(() => _consentBusy = false);
    }
  }

  Widget _consentSection() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        _section(_english ? 'Sharing with another doctor' : 'مشاركة الملف مع طبيب آخر'),
        Text(
          _english
              ? 'Enter the centre code and the doctor’s verified licence. You choose the purpose and can revoke access at any time.'
              : 'أدخل كود المركز ورقم ترخيص الطبيب المعتمد. أنت تحدد الغرض ويمكنك سحب الموافقة في أي وقت.',
          style: TextStyle(color: Theme.of(context).colorScheme.onSurfaceVariant, fontSize: 12, height: 1.5),
        ),
        const SizedBox(height: AppSpacing.md),
        _field(_providerCode, _english ? 'Centre code' : 'كود المركز',),
        _field(_doctorLicense, _english ? 'Doctor licence number' : 'رقم ترخيص الطبيب', keyboard: TextInputType.number),
        _field(_consentPurpose, _english ? 'Purpose of access' : 'غرض الاطلاع'),
        OutlinedButton.icon(
          onPressed: _consentBusy ? null : _previewConsent,
          icon: const Icon(Icons.person_search_outlined),
          label: Text(_english ? 'Verify doctor' : 'التحقق من الطبيب'),
        ),
        if (_consentPreview != null) ...<Widget>[
          const SizedBox(height: AppSpacing.sm),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(_text(_consentPreview!['doctor_name']), style: const TextStyle(fontWeight: FontWeight.w700)),
                  Text(_text(_consentPreview!['provider_name'])),
                  const SizedBox(height: AppSpacing.sm),
                  FilledButton(
                    onPressed: _consentBusy ? null : _grantConsent,
                    child: Text(_english ? 'Confirm and grant access' : 'تأكيد ومنح صلاحية الاطلاع'),
                  ),
                ],
              ),
            ),
          ),
        ],
        if (_consents.isNotEmpty) ...<Widget>[
          const SizedBox(height: AppSpacing.md),
          for (final consent in _consents)
            Card(
              child: ListTile(
                title: Text(_text(consent['doctor_name'])),
                subtitle: Text(
                  '${_text(consent['provider_name'])} · ${_text(consent['purpose'])}\n'
                  '${consent['active'] == true ? (_english ? 'Active' : 'سارية') : (_english ? 'Revoked' : 'مسحوبة')}',
                ),
                isThreeLine: true,
                trailing: consent['active'] == true
                    ? TextButton(
                        onPressed: _consentBusy ? null : () => _revokeConsent(_text(consent['id'])),
                        child: Text(_english ? 'Revoke' : 'سحب'),
                      )
                    : null,
              ),
            ),
        ],
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final title = _english ? 'Medical file' : 'الملف الطبي الكامل';
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: _loading
          ? const LoadingView(rows: 5)
          : _error != null
              ? ErrorView(error: _error!, onRetry: _load)
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(AppSpacing.lg),
                    children: <Widget>[
                      _section(_english ? 'Medical profile' : 'البيانات الطبية الثابتة'),
                      _field(_blood, _english ? 'Blood group' : 'فصيلة الدم'),
                      _field(_conditions, _english ? 'Chronic conditions (one per line)' : 'الأمراض المزمنة (كل مرض في سطر)'),
                      _field(_allergies, _english ? 'Allergies (one per line)' : 'الحساسية (كل نوع في سطر)'),
                      _field(_medications, _english ? 'Current medications (one per line)' : 'الأدوية الحالية (كل دواء في سطر)'),
                      _field(_contactName, _english ? 'Emergency contact name' : 'اسم جهة اتصال الطوارئ'),
                      _field(_contactPhone, _english ? 'Emergency contact phone' : 'هاتف الطوارئ', keyboard: TextInputType.phone),
                      _field(_contactRelation, _english ? 'Relationship' : 'صلة القرابة'),
                      const SizedBox(height: AppSpacing.md),
                      FilledButton(
                        onPressed: _saving ? null : _save,
                        child: _saving
                            ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                            : Text(_english ? 'Save medical profile' : 'حفظ البيانات الطبية'),
                      ),
                      const SizedBox(height: AppSpacing.xl),
                      _consentSection(),
                      const SizedBox(height: AppSpacing.xl),
                      _section(_english ? 'Visit history' : 'سجل الزيارات الطبية'),
                      ..._visits(),
                    ],
                  ),
                ),
    );
  }

  Widget _section(String title) => Padding(
        padding: const EdgeInsets.only(bottom: AppSpacing.md, top: AppSpacing.sm),
        child: Text(title, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700)),
      );

  Widget _field(TextEditingController controller, String label, {TextInputType? keyboard}) => Padding(
        padding: const EdgeInsets.only(bottom: AppSpacing.md),
        child: TextField(
          controller: controller,
          keyboardType: keyboard,
          maxLines: keyboard == null ? 2 : 1,
          decoration: InputDecoration(labelText: label, border: const OutlineInputBorder()),
        ),
      );

  Future<List<MedicalRecordAttachment>> _attachments(String appointmentId) =>
      _attachmentLoads.putIfAbsent(
        appointmentId,
        () => AppScope.of(context).appointments.attachments(appointmentId),
      );

  Widget _attachmentSection(String appointmentId) => FutureBuilder<List<MedicalRecordAttachment>>(
        future: _attachments(appointmentId),
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Padding(
              padding: EdgeInsets.symmetric(vertical: AppSpacing.sm),
              child: LinearProgressIndicator(),
            );
          }
          if (snapshot.hasError) {
            return Text(_english ? 'Attachments could not be loaded.' : 'تعذر تحميل المرفقات.');
          }
          final files = snapshot.data ?? const <MedicalRecordAttachment>[];
          if (files.isEmpty) return const SizedBox.shrink();
          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              const SizedBox(height: AppSpacing.sm),
              Text(_english ? 'Reports and prescriptions' : 'التحاليل والأشعة والروشتات', style: const TextStyle(fontWeight: FontWeight.w600)),
              for (final file in files)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  dense: true,
                  leading: Icon(file.isPdf ? Icons.picture_as_pdf_outlined : Icons.image_outlined),
                  title: Text(file.filename, maxLines: 2, overflow: TextOverflow.ellipsis),
                  subtitle: Text('${(file.byteSize / 1024).ceil()} KB'),
                  onTap: file.downloadUrl == null ? null : () => openExternal(file.downloadUrl!),
                ),
            ],
          );
        },
      );

  String _visitDate(Object? value) {
    final parsed = tryParseApiInstant(_text(value));
    if (parsed == null) return _text(value);
    return formatDayTime(parsed, Localizations.localeOf(context).languageCode);
  }

  List<Widget> _visits() {
    final raw = _file['visits'];
    if (raw is! List || raw.isEmpty) {
      return <Widget>[Text(_english ? 'No visits recorded yet.' : 'لا توجد زيارات مسجلة حتى الآن.')];
    }
    return raw.whereType<Map<String, dynamic>>().map((visit) {
      final records = visit['records'] is List ? visit['records'] as List<dynamic> : const <dynamic>[];
      return Card(
        margin: const EdgeInsets.only(bottom: AppSpacing.md),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(_text(visit['doctor_name']).isEmpty ? (_english ? 'Doctor visit' : 'زيارة طبية') : _text(visit['doctor_name']), style: const TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 4),
              Text(_visitDate(visit['starts_at'])),
              const SizedBox(height: AppSpacing.sm),
              for (final record in records.whereType<Map<String, dynamic>>())
                ...<Widget>[
                  if (_text(record['diagnosis']).isNotEmpty) Text((_english ? 'Diagnosis' : 'التشخيص') + ': ' + _text(record['diagnosis'])),
                  if (_text(record['notes']).isNotEmpty) Text((_english ? 'Notes' : 'ملاحظات') + ': ' + _text(record['notes'])),
                ],
              _attachmentSection(_text(visit['appointment_id'])),
            ],
          ),
        ),
      );
    }).toList(growable: false);
  }
}
