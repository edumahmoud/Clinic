import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter_test/flutter_test.dart';

/// A price the centre has not set yet is not a free service.
///
/// The API answers `price_minor: null` for a service priced after the examination, and 0
/// for one that is genuinely free. The model already knew the difference; the two lists
/// that draw a service card asked `priceMinor == 0` and wrote «مجاناً» over both.
void main() {
  Map<String, dynamic> offering(Object? price) => <String, dynamic>{
        'id': 'o1',
        'branch_id': 'b1',
        'doctor_profile_id': 'd1',
        'provider_service_id': 's1',
        'booking_mode': 'instant',
        'duration_minutes': 30,
        'price_minor': price,
        'currency': 'EGP',
        'collection_policy': 'pay_at_clinic',
        'status': 'active',
      };

  test('a price decided later is not known, and is not zero', () {
    final Offering later = Offering.fromJson(offering(null));

    expect(later.priceKnown, isFalse);
  });

  test('a genuinely free service is known, and is zero', () {
    final Offering free = Offering.fromJson(offering(0));

    expect(free.priceKnown, isTrue);
    expect(free.priceMinor, 0);
  });

  test('a priced service keeps its number', () {
    final Offering priced = Offering.fromJson(offering(60000));

    expect(priced.priceKnown, isTrue);
    expect(priced.priceMinor, 60000);
  });
}
