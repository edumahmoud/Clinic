import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../data/patient_file_repository.dart';

/// The patient writes their own health information.
///
/// The four facts a dentist asks before touching anything, plus who to call in
/// an emergency. The API owns the rules and answers with the profile it stored,
/// so this page returns that profile and the file draws it - the patient sees
/// what was actually saved, not what they typed.
///
/// Opened with a profile it draws that one; opened on its own - which is what
/// «المعلومات الصحية» in the account does - it reads the profile first, so the
/// form starts from what is stored rather than from five empty boxes.
class PatientFileEditPage extends StatefulWidget {
  const PatientFileEditPage({super.key, this.profile});

  final PatientProfile? profile;

  @override
  State<PatientFileEditPage> createState() => _PatientFileEditPageState();
}

class _PatientFileEditPageState extends State<PatientFileEditPage> {
  static const List<String> _bloodTypes = <String>[
    'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-',
  ];

  late final TextEditingController _allergies;
  late final TextEditingController _chronic;
  late final TextEditingController _medications;
  late final TextEditingController _contactName;
  late final TextEditingController _contactPhone;
  String? _bloodType;
  bool _saving = false;
  String? _failure;
  bool _reading = false;
  bool _started = false;

  @override
  void initState() {
    super.initState();
    final PatientProfile? profile = widget.profile;
    _allergies = TextEditingController(text: profile?.allergies.join('، ') ?? '');
    _chronic = TextEditingController(
      text: profile?.chronicConditions.join('، ') ?? '',
    );
    _medications = TextEditingController(
      text: profile?.medications.join('، ') ?? '',
    );
    _contactName = TextEditingController(
      text: profile?.emergencyContactName ?? '',
    );
    _contactPhone = TextEditingController(
      text: profile?.emergencyContactPhone ?? '',
    );
    final String? blood = profile?.bloodType;
    _bloodType = blood != null && _bloodTypes.contains(blood) ? blood : null;
    _reading = profile == null;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_reading && !_started) {
      _started = true;
      _read();
    }
  }

  /// Reads what the API stored, so a form opened from the account starts from
  /// the patient's own answers instead of blank fields that would overwrite them.
  Future<void> _read() async {
    final scope = AppScope.of(context);
    final repository = PatientFileRepository(
      appointments: scope.appointments,
      marketplace: scope.marketplace,
      locale: Localizations.localeOf(context).languageCode,
    );
    PatientProfile? profile;
    try {
      profile = await repository.profile();
    } catch (_) {
      profile = null;
    }
    if (!mounted) {
      return;
    }
    setState(() {
      if (profile != null) {
        _allergies.text = profile.allergies.join('، ');
        _chronic.text = profile.chronicConditions.join('، ');
        _medications.text = profile.medications.join('، ');
        _contactName.text = profile.emergencyContactName ?? '';
        _contactPhone.text = profile.emergencyContactPhone ?? '';
        final String? blood = profile.bloodType;
        _bloodType = blood != null && _bloodTypes.contains(blood) ? blood : null;
      }
      _reading = false;
    });
  }

  @override
  void dispose() {
    _allergies.dispose();
    _chronic.dispose();
    _medications.dispose();
    _contactName.dispose();
    _contactPhone.dispose();
    super.dispose();
  }

  /// One line of words: the patient separates them with a comma or a new line.
  static List<String> _words(String value) => value
      .split(RegExp(r'[،,\n]'))
      .map((String one) => one.trim())
      .where((String one) => one.isNotEmpty)
      .toList(growable: false);

  Future<void> _save() async {
    setState(() {
      _saving = true;
      _failure = null;
    });

    final scope = AppScope.of(context);
    final repository = PatientFileRepository(
      appointments: scope.appointments,
      marketplace: scope.marketplace,
      locale: Localizations.localeOf(context).languageCode,
    );

    try {
      final saved = await repository.saveProfile(
        bloodGroup: _bloodType,
        allergies: _words(_allergies.text),
        chronicConditions: _words(_chronic.text),
        currentMedications: _words(_medications.text),
        emergencyContactName: _contactName.text,
        emergencyContactPhone: _contactPhone.text,
      );
      if (!mounted) {
        return;
      }
      Navigator.of(context).pop(saved);
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      // The API's own words: a refused field is named by the server, and the
      // screen repeats it rather than inventing a friendlier sentence.
      setState(() {
        _failure = error.message;
        _saving = false;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _failure = '$error';
        _saving = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('medicalFile.editTitle'))),
      body: _reading
          ? const LoadingView()
          : SafeArea(
        bottom: false,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.lg,
            AppSpacing.md,
            AppSpacing.lg,
            AppSpacing.xxxl,
          ),
          children: <Widget>[
            Text(
              l10n.t('medicalFile.editBody'),
              style: const TextStyle(fontSize: 13, height: 1.5, color: AppColors.muted),
            ),
            const SizedBox(height: AppSpacing.lg),
            InputDecorator(
              decoration: InputDecoration(
                labelText: l10n.t('medicalFile.bloodType'),
              ),
              child: DropdownButtonHideUnderline(
                child: DropdownButton<String>(
                  value: _bloodType,
                  isExpanded: true,
                  hint: Text(l10n.t('medicalFile.bloodTypeHint')),
                  items: <DropdownMenuItem<String>>[
                    for (final String type in _bloodTypes)
                      DropdownMenuItem<String>(value: type, child: Text(type)),
                  ],
                  onChanged: _saving
                      ? null
                      : (String? value) => setState(() => _bloodType = value),
                ),
              ),
            ),
            const SizedBox(height: AppSpacing.md),
            TextField(
              controller: _allergies,
              enabled: !_saving,
              decoration: InputDecoration(
                labelText: l10n.t('medicalFile.allergies'),
                helperText: l10n.t('medicalFile.listHint'),
              ),
            ),
            const SizedBox(height: AppSpacing.md),
            TextField(
              controller: _chronic,
              enabled: !_saving,
              decoration: InputDecoration(
                labelText: l10n.t('medicalFile.chronic'),
                helperText: l10n.t('medicalFile.listHint'),
              ),
            ),
            const SizedBox(height: AppSpacing.md),
            TextField(
              controller: _medications,
              enabled: !_saving,
              decoration: InputDecoration(
                labelText: l10n.t('medicalFile.medications'),
                helperText: l10n.t('medicalFile.listHint'),
              ),
            ),
            const SizedBox(height: AppSpacing.md),
            TextField(
              controller: _contactName,
              enabled: !_saving,
              decoration: InputDecoration(
                labelText: l10n.t('medicalFile.emergencyName'),
              ),
            ),
            const SizedBox(height: AppSpacing.md),
            TextField(
              controller: _contactPhone,
              enabled: !_saving,
              keyboardType: TextInputType.phone,
              decoration: InputDecoration(
                labelText: l10n.t('medicalFile.emergencyPhone'),
              ),
            ),
            if (_failure != null) ...<Widget>[
              const SizedBox(height: AppSpacing.md),
              Text(
                _failure!,
                style: const TextStyle(fontSize: 13, color: AppColors.danger),
              ),
            ],
            const SizedBox(height: AppSpacing.xl),
            FilledButton(
              onPressed: _saving ? null : _save,
              child: Text(
                _saving ? l10n.t('medicalFile.saving') : l10n.t('medicalFile.save'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
