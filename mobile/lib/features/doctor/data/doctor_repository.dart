import '../../../core/net/api_client.dart';
import '../models/doctor_appointment.dart';

/// The doctor's narrow surface on the phone.
///
/// Two calls only: the caller's own agenda, and one of two verbs on one of those
/// appointments. The general staff transition table stays behind its gate and is
/// never reachable from here.
class DoctorRepository {
  DoctorRepository(this._api);

  final ApiClient _api;

  Future<List<DoctorAppointment>> agenda({DateTime? from, DateTime? to}) async {
    final start = from ?? DateTime.now();
    final end = to ?? start.add(const Duration(days: 7));
    final json = await _api.get(
      '/me/doctor/appointments',
      query: <String, String>{'from': _date(start), 'to': _date(end)},
    );
    final data = json['data'];
    if (data is! List) {
      return const <DoctorAppointment>[];
    }
    return data
        .whereType<Map<String, dynamic>>()
        .map(DoctorAppointment.fromJson)
        .toList(growable: false);
  }

  Future<void> confirm(String appointmentId, DoctorAction action) async {
    await _api.post(
      '/me/doctor/appointments/$appointmentId/confirm',
      body: <String, String>{'action': action.wire},
    );
  }

  String _date(DateTime value) {
    final local = value.toLocal();
    return '${local.year}-${local.month.toString().padLeft(2, '0')}-${local.day.toString().padLeft(2, '0')}';
  }
}
