import 'package:clinicflow/core/config.dart';
import 'package:clinicflow/core/media.dart';
import 'package:clinicflow/features/appointments/models/appointment.dart';
import 'package:flutter_test/flutter_test.dart';

/// A picture's address, whole or as a path the API sent.
void main() {
  test('a relative path hangs off the host, not off /api/v1', () {
    expect(
      mediaUrl('doctors/photo-1.jpg'),
      '${AppConfig.apiBaseUrl.replaceFirst('/api/v1', '')}/doctors/photo-1.jpg',
    );
    expect(
      mediaUrl('/doctors/photo-1.jpg'),
      '${AppConfig.apiBaseUrl.replaceFirst('/api/v1', '')}/doctors/photo-1.jpg',
    );
  });

  test('a full address is left exactly as it is', () {
    const String url = 'https://images.example.test/a.jpg';
    expect(mediaUrl(url), url);
  });

  test('nothing stays nothing', () {
    expect(mediaUrl(null), isNull);
    expect(mediaUrl(''), isNull);
    expect(mediaUrl('   '), isNull);
  });

  test('the appointment carries the doctor the API sends with it', () {
    final appointment = Appointment.fromJson(<String, dynamic>{
      'id': 'appt1',
      'provider_id': 'prov1',
      'branch_id': 'br1',
      'doctor_profile_id': 'doc1',
      'offering_id': 'off1',
      'status': 'confirmed',
      'starts_at': '2027-03-10T08:00:00Z',
      'ends_at': '2027-03-10T08:30:00Z',
      'duration_minutes': 30,
      'price_minor': 35000,
      'currency': 'EGP',
      'doctor_name': 'د. منى فؤاد',
      'doctor_specialty': 'تقويم أسنان',
      'doctor_photo_url': 'doctors/photo-1.jpg',
      'doctor_avatar_url': null,
    });

    expect(appointment.doctorName, 'د. منى فؤاد');
    expect(appointment.doctorSpecialty, 'تقويم أسنان');
    expect(appointment.doctorPhotoUrl, 'doctors/photo-1.jpg');
  });
}
