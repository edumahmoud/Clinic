/// A prescription the visit produced, as the API answers it for the patient.
///
/// A correction is a new prescription that points at the one it corrects, so the API
/// answers a chain: the original and every amendment after it. The patient reads the
/// current one - the chain is the story of the script, not two prescriptions to take.
class Prescription {
  const Prescription({
    required this.id,
    required this.appointmentId,
    this.doctorName,
    this.instructions,
    this.createdAt,
    this.lines = const <PrescriptionLine>[],
  });

  final String id;
  final String appointmentId;
  final String? doctorName;
  final String? instructions;
  final DateTime? createdAt;
  final List<PrescriptionLine> lines;

  factory Prescription.fromJson(Map<String, dynamic> json) => Prescription(
    id: '${json['id']}',
    appointmentId: '${json['appointment_id'] ?? ''}',
    doctorName: (json['doctor_name'] as String?)?.trim(),
    instructions: (json['instructions'] as String?)?.trim(),
    createdAt: DateTime.tryParse('${json['created_at'] ?? ''}'),
    lines: (json['lines'] as List<dynamic>? ?? const <dynamic>[])
        .whereType<Map<String, dynamic>>()
        .map(PrescriptionLine.fromJson)
        .toList(growable: false),
  );
}

/// One drug on the prescription: what, how much, how often, for how long.
class PrescriptionLine {
  const PrescriptionLine({
    required this.drugName,
    this.dose,
    this.frequency,
    this.duration,
    this.quantity,
    this.route,
    this.instructions,
  });

  final String drugName;
  final String? dose;
  final String? frequency;
  final String? duration;
  final String? quantity;
  final String? route;
  final String? instructions;

  factory PrescriptionLine.fromJson(Map<String, dynamic> json) {
    String? text(Object? value) {
      final trimmed = '${value ?? ''}'.trim();

      return trimmed.isEmpty ? null : trimmed;
    }

    return PrescriptionLine(
      drugName: text(json['drug_name']) ?? '',
      dose: text(json['dose']),
      frequency: text(json['frequency']),
      duration: text(json['duration']),
      quantity: text(json['quantity']),
      route: text(json['route']),
      instructions: text(json['instructions']),
    );
  }
}
