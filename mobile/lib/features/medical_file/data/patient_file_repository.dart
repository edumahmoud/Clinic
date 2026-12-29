import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../appointments/data/appointment_view.dart';
import '../../appointments/data/appointments_repository.dart';
import '../../appointments/models/appointment.dart';
import '../../marketplace/data/marketplace_repository.dart';
import 'medical_file.dart';

/// What a patient's medical file says about them, apart from their visits.
///
/// The four fields are the ones a dentist asks before touching anything. Every
/// one of them is optional: a file with nothing recorded is a file, not an
/// error, and the screen says so rather than drawing empty rows.
class PatientProfile {
  const PatientProfile({
    this.bloodType,
    this.allergies = const <String>[],
    this.medications = const <String>[],
    this.chronicConditions = const <String>[],
    this.emergencyContactName,
    this.emergencyContactPhone,
  });

  final String? bloodType;
  final List<String> allergies;
  final List<String> medications;
  final List<String> chronicConditions;
  final String? emergencyContactName;
  final String? emergencyContactPhone;

  /// Whether there is anything to draw. A profile the API answered with nothing
  /// is the same as no profile at all.
  bool get isEmpty =>
      (bloodType ?? '').trim().isEmpty &&
      allergies.isEmpty &&
      medications.isEmpty &&
      chronicConditions.isEmpty;
}

/// The patient's own file: what is known about them, and the visits behind it.
///
/// The visits are the API's own records - one per appointment, newest first -
/// so this reads the appointments it already lists rather than inventing a
/// second way to ask. The profile above them is the part the API does not
/// answer yet; when it does, this is the one place that changes.
class PatientFileRepository {
  PatientFileRepository({
    required AppointmentsRepository appointments,
    required MarketplaceRepository marketplace,
    required String locale,
  }) : _appointments = appointments,
       _marketplace = marketplace,
       _locale = locale;

  final AppointmentsRepository _appointments;
  final MarketplaceRepository _marketplace;
  final String _locale;

  /// The visits the doctor has written up, newest first.
  Future<List<AppointmentView>> visitsWithNotes() async {
    final page = await _appointments.list(past: true);
    final views = await AppointmentPresenter(
      _marketplace,
      _locale,
    ).resolveAll(page.value);

    // The API says which visits have a note, so the list is built from that
    // flag: no request per visit, and a visit the doctor has not written up
    // yet simply is not here.
    final withNote = views
        .where((AppointmentView view) => view.appointment.hasMedicalRecord == true)
        .toList(growable: false);
    final unknown = views
        .where((AppointmentView view) => view.appointment.hasMedicalRecord == null)
        .toList(growable: false);

    if (unknown.isEmpty) {
      return withNote;
    }

    // A deployment that does not send the flag still gets an honest list: one
    // ask per visit, a few at a time.
    final found = <AppointmentView>[...withNote];
    const int batch = 4;
    for (int i = 0; i < unknown.length; i += batch) {
      final slice = unknown.skip(i).take(batch);
      final answers = await Future.wait(
        slice.map(
          (AppointmentView view) => _appointments.record(view.appointment.id).then(
            (MedicalRecord? record) =>
                MapEntry<AppointmentView, bool>(view, record != null),
          ),
        ),
      );
      for (final entry in answers) {
        if (entry.value) {
          found.add(entry.key);
        }
      }
    }
    found.sort(
      (AppointmentView a, AppointmentView b) =>
          b.appointment.startsAt.compareTo(a.appointment.startsAt),
    );
    return found;
  }

  /// The file the API already answers in full: the four facts and every visit.
  ///
  /// The visits come from this one call, so a visit with no note is still a visit
  /// in the list, and the prescription a visit produced is read here rather than
  /// asked for again per visit.
  Future<MedicalFile?> file() async {
    try {
      final json = await _appointments.medicalFile();
      return MedicalFile.fromJson(json);
    } on ApiException {
      return null;
    }
  }

  /// What is known about the patient, read from the one route that carries it.
  ///
  /// The values are the API's own: `blood_group`, `allergies`,
  /// `chronic_conditions` and `current_medications`, exactly the fields the
  /// provider's copy of this file shows. A field the API sends empty stays
  /// empty here, and the screens say so instead of hiding the row. Null only
  /// when the API answers with no profile at all.
  Future<PatientProfile?> profile() async {
    Map<String, dynamic>? json;
    try {
      json = await _appointments.medicalFileProfile();
    } on ApiException {
      // The profile is the optional half of this file: a deployment that has
      // no route for it, or an answer the patient is not allowed to read,
      // leaves the visits below it intact rather than blanking the screen.
      return null;
    }
    if (json == null) {
      return null;
    }

    List<String> words(Object? value) {
      if (value is! List) {
        return const <String>[];
      }
      return value
          .map((Object? item) => '${item ?? ''}'.trim())
          .where((String item) => item.isNotEmpty)
          .toList(growable: false);
    }

    final String? blood = (json['blood_group'] as String?)?.trim();
    String? contact(Object? value) {
      final text = '${value ?? ''}'.trim();
      return text.isEmpty ? null : text;
    }

    return PatientProfile(
      bloodType: (blood ?? '').isEmpty ? null : blood,
      allergies: words(json['allergies']),
      medications: words(json['current_medications']),
      chronicConditions: words(json['chronic_conditions']),
      emergencyContactName: contact(json['emergency_contact_name']),
      emergencyContactPhone: contact(json['emergency_contact_phone']),
    );
  }

  /// Saves the patient's own answers and returns the profile the API stored.
  ///
  /// The API owns the rules, so what comes back is what the screen draws: the
  /// patient sees their own words, not the ones they typed a moment ago.
  Future<PatientProfile?> saveProfile({
    String? bloodGroup,
    List<String> allergies = const <String>[],
    List<String> chronicConditions = const <String>[],
    List<String> currentMedications = const <String>[],
    String? emergencyContactName,
    String? emergencyContactPhone,
  }) async {
    final json = await _appointments.saveMedicalFileProfile(<String, dynamic>{
      'blood_group': (bloodGroup ?? '').trim().isEmpty ? null : bloodGroup,
      'allergies': allergies,
      'chronic_conditions': chronicConditions,
      'current_medications': currentMedications,
      'emergency_contact_name':
          (emergencyContactName ?? '').trim().isEmpty ? null : emergencyContactName,
      'emergency_contact_phone':
          (emergencyContactPhone ?? '').trim().isEmpty
          ? null
          : emergencyContactPhone,
    });
    if (json == null) {
      return null;
    }

    List<String> words(Object? value) {
      if (value is! List) {
        return const <String>[];
      }
      return value
          .map((Object? item) => '${item ?? ''}'.trim())
          .where((String item) => item.isNotEmpty)
          .toList(growable: false);
    }

    String? contact(Object? value) {
      final text = '${value ?? ''}'.trim();
      return text.isEmpty ? null : text;
    }

    final String? blood = (json['blood_group'] as String?)?.trim();

    return PatientProfile(
      bloodType: (blood ?? '').isEmpty ? null : blood,
      allergies: words(json['allergies']),
      medications: words(json['current_medications']),
      chronicConditions: words(json['chronic_conditions']),
      emergencyContactName: contact(json['emergency_contact_name']),
      emergencyContactPhone: contact(json['emergency_contact_phone']),
    );
  }
}

/// The label a profile row is drawn under, in the language of the screen.
String profileRowLabel(L10n l10n, String key) => l10n.t(key);
