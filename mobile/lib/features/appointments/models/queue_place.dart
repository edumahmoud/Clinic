/// Where a visit stands in the queue, while the patient is in the building.
///
/// The API answers with numbers and a basis, never with a sentence: the words
/// are the app's, so the same answer reads in Arabic and in English.
class QueuePlace {
  const QueuePlace({
    required this.state,
    this.position,
    this.waitingAhead,
    this.estimatedMinutes,
    this.basis = '',
  });

  /// `not_waiting`, `waiting`, `with_doctor`, `finished`.
  final String state;

  /// The patient's place among the people checked in for the same doctor.
  final int? position;
  final int? waitingAhead;

  /// The wait, in minutes, or null when it is not known.
  final int? estimatedMinutes;

  /// Why the wait is a number or not: `known`, `unknown`, `no_doctor`,
  /// `with_doctor`, `not_waiting`.
  final String basis;

  /// Only a patient who has arrived has a place to read.
  bool get isVisible => state == 'waiting' || state == 'with_doctor';

  bool get isWithDoctor => state == 'with_doctor';

  factory QueuePlace.fromJson(Map<String, dynamic> json) {
    return QueuePlace(
      state: (json['state'] ?? 'not_waiting') as String,
      position: json['position'] as int?,
      waitingAhead: json['waiting_ahead'] as int?,
      estimatedMinutes: json['estimated_minutes'] as int?,
      basis: (json['estimate_basis'] ?? '') as String,
    );
  }
}
