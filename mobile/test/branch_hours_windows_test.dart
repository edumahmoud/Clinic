import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter_test/flutter_test.dart';

/// A day the centre cuts in two shows both halves.
///
/// The API returns a branch's week twice: `opening_hours` as one string per day,
/// which cannot say a midday break, and `hours` as the windows themselves. The
/// branch page prints the windows when they arrive, so a clinic that closes at
/// one and reopens at two does not read as open straight through.
void main() {
  test('a day with a midday break arrives as two windows', () {
    final Offering offering = Offering.fromJson(<String, dynamic>{
      'id': 'offering-1',
      'service_id': 'service-1',
      'doctor_profile_id': 'doctor-1',
      'branch_id': 'branch-1',
      'booking_mode': 'slot',
      'duration_minutes': 30,
      'price_minor': 30000,
      'currency': 'EGP',
      'collection_policy': 'pay_at_clinic',
      'branch': <String, dynamic>{
        'id': 'branch-1',
        'name': 'TAMEIA',
        'opening_hours': <String, dynamic>{'sat': '09:00-17:00'},
        'hours': <String, dynamic>{
          'sat': <String, dynamic>{
            'closed': false,
            'windows': <dynamic>[
              <String, dynamic>{'from': '09:00', 'to': '13:00'},
              <String, dynamic>{'from': '14:00', 'to': '17:00'},
            ],
          },
          // A day nobody wrote: not closed, just not said.
          'sun': <String, dynamic>{'closed': false, 'windows': <dynamic>[]},
        },
      },
    });

    expect(offering.branchDays?['sat']?.windows, <String>[
      '09:00 – 13:00',
      '14:00 – 17:00',
    ]);
    // A day nobody wrote: not open, not shut.
    expect(offering.branchDays?['sun']?.closed, isFalse);
    expect(offering.branchDays?['sun']?.notSaid, isTrue);
    // The old shape still arrives, unchanged, for every caller that reads it.
    expect(offering.branchHours?['sat'], '09:00-17:00');
  });
}
