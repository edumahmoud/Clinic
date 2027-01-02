import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

/// A stand-in for the Laravel API.
///
/// It answers the same shapes the controllers return, so the tests exercise the
/// real client, the real models and the real repositories — only the socket is
/// replaced.
class FakeBackend {
  FakeBackend();

  static const String baseUrl = 'https://api.test/api/v1';

  bool offline = false;

  /// Rows the specialties route answers with, when a test wants its own list
  /// (pictures included) instead of the shared fixture.
  List<Map<String, dynamic>>? specialtyRows;

  /// Offerings that answer with an empty calendar, for the screens that have to
  /// say "no free time" or look further than the cheapest service.
  final Set<String> emptyOfferings = <String>{};
  bool emptyBookings = false;

  /// The status the details route answers with, when a test wants a visit that
  /// has already moved past booking - checked in, in the chair, or finished.
  String? appointmentStatus;

  /// How many upcoming visits the list carries. More than one is the row of
  /// cards the home swipes through; one is the single card it has always been.
  int upcomingCount = 1;
  bool refuseCancel = false;

  /// The API refuses a booking because the phone is not confirmed: a 403 that
  /// carries the machine-readable reason, the shape the live API sends.
  bool refuseBookingForPhone = false;

  /// The centre's one-visit-a-day rule: the booking is refused because the
  /// patient already has a visit on that day. The reason is the API's own.
  bool refuseBookingSameDay = false;

  /// The other conflict: the slot went to another patient between picking it
  /// and confirming.
  bool refuseBookingSlotTaken = false;

  /// The same refusal on the availability route, which is where the reschedule
  /// screen asks first.
  bool refuseAvailabilityForPhone = false;

  /// What the delivery route says about the message: null means the route is
  /// not there (an older deployment), 'failed' means the provider refused it,
  /// and [deliveryReason] is its own word on why.
  String? deliveryStatus;
  String? deliveryReason;

  /// The code request itself is refused with this reason, and this status -
  /// the live API answers 422 for a number with no account and 429 for a limit
  /// it keeps.
  String? refuseCodeWith;
  int refuseCodeStatus = 503;

  /// The password login is refused with this reason, the way the live API
  /// answers a wrong password or a staff account.
  String? refuseLoginWith;

  /// The departments route fails: the tab has to say so, not "no departments".
  bool failCategories = false;
  String code = '123456';
  String phone = '+201555614624';
  Map<String, dynamic>? lastProfilePatch;
  List<Map<String, dynamic>> memberships = <Map<String, dynamic>>[];
  bool doctorAgendaMissing = false;
  bool hasPatientRecord = true;
  bool platformAdmin = false;
  final List<String> doctorActions = <String>[];
  bool refuseNoShow = false;
  int bookings = 0;
  int cancelCalls = 0;
  final List<String> idempotencyKeys = <String>[];
  final List<String> requestedPaths = <String>[];
  String? registeredName;
  String? registeredPhone;
  Map<String, dynamic>? lastRegisterBody;

  /// When set, registration answers 422 with an error on this field, the way
  /// the API does when a rule it added is not met.
  String? registerRefusesField;

  /// When set, the registration request itself is refused with this reason, the
  /// shape the live API sends: a number already taken, a name missing, a number
  /// of registrations past the limit (429).
  String? refuseRegisterWith;
  int refuseRegisterStatus = 422;

  /// When set, the step that writes the account is refused with this reason -
  /// an expired code, a number taken while the code was in flight - and this
  /// status, which is 429 once the attempts are used up.
  String? refuseVerifyWith;
  int refuseVerifyStatus = 422;
  String registrationCode = '654321';

  late final http.Client client = MockClient(_handle);

  final Map<String, dynamic> user = <String, dynamic>{
    'id': 'u1',
    'name': 'Mahmoud Ramadan',
    'email': 'mahmoud@example.com',
    'phone': '+201555614624',
    'account_status': 'active',
    'last_authenticated_at': '2026-12-18T20:00:00+00:00',
    // Confirmed at sign-in: the account screen says so, and a test that wants
    // the unconfirmed state sets this to null.
    'phone_verified_at': '2026-12-18T20:00:00+00:00',
  };

  final Map<String, dynamic> patient = <String, dynamic>{
    'id': 'p1',
    'display_name': 'Mahmoud Ramadan',
    'phone': '+201555614624',
    'locale': 'ar',
    'status': 'active',
    'email': 'mahmoud@example.com',
    'date_of_birth': '1996-07-28',
    'phone_verified_at': '2026-12-18T20:00:00+00:00',
  };

  Map<String, dynamic> profilePatient() => patient;

  /// The last body the app PUT to the health profile, so a test can hold the
  /// screen to what it actually sent.
  Map<String, dynamic>? lastMedicalProfilePut;

  /// What `GET /me/medical-file` answers with under `profile`. The fields are
  /// the API's own names, so a test that wants a file with nothing recorded
  /// sets this to null.

  Map<String, dynamic>? medicalProfile = <String, dynamic>{
    'blood_group': 'O+',
    'chronic_conditions': <String>['ضغط مرتفع'],
    'allergies': <String>['البنسلين', 'المكسرات'],
    'current_medications': <String>['كونكور 5 مجم'],
    'emergency_contact_name': 'سارة رمضان',
    'emergency_contact_phone': '+201000000000',
    'emergency_contact_relationship': 'أخت',
  };

  /// What `GET /me/medical-file` answers under `visits`: the visits behind the
  /// file, each with its notes, files and prescription. Empty by default, so a
  /// test that wants history says what history it wants.
  List<Map<String, dynamic>> medicalVisits = <Map<String, dynamic>>[];

  /// A third doctor in the catalogue, for the lists that need a full row.
  bool thirdDoctor = false;

  /// `GET /marketplace/providers/{id}/branches` - the centre's own branch rows.
  /// Null answers none, which is what the home showed before this route was
  /// stubbed here.
  List<Map<String, dynamic>>? branchesJson;

  /// `GET /marketplace/providers/{id}/banners` - the pictures the centre put on
  /// the patient's home. Null answers the empty shape the API always sends.
  Map<String, dynamic>? bannersJson;

  /// When true the banners route fails, so a test can check the home hides the
  /// section instead of showing an error.
  bool failBanners = false;

  /// A second branch for the centre: the sibling doctor works at «مركز المسلة»
  /// instead of «فرع مدينة نصر», so a test can filter by branch.
  bool secondBranch = false;

  /// `GET /marketplace/providers/{id}/doctors` - the centre's doctors over a
  /// window. Empty unless a test says what the week holds.
  List<Map<String, dynamic>> doctorsList = <Map<String, dynamic>>[];

  /// `GET /marketplace/doctors/{id}` - one doctor's own week.
  Map<String, dynamic>? doctorWeekJson;

  /// When set, the availability route answers these slots instead of its own
  /// week: a test that books a specific published hour says which hour exists.
  List<Map<String, dynamic>>? availabilitySlots;

  /// The times somebody already has, answered under `taken`.
  List<Map<String, dynamic>> availabilityTaken = <Map<String, dynamic>>[];

  /// A week per offering, when a test needs two branches to answer with their
  /// own hours: offering id to the slots that offering holds.
  Map<String, List<Map<String, dynamic>>> availabilityByOffering =
      <String, List<Map<String, dynamic>>>{};

  /// How many times a picture was uploaded, for the tests that watch the wire.
  int photoUploads = 0;

  /// When false, the upload answers with an address the profile read does not
  /// carry yet: the state that left the circle on the letters.
  bool photoInProfile = true;
  String? uploadedPhotoUrl;

  static const String previewProviderId =
      'd5eb2c1a-3d0f-4217-81fd-cd028ebe1760';

  /// A centre with the client's seven departments and four doctors, for the
  /// screens that count doctors per department.
  static const String departmentProviderId = 'prov-departments';

  final List<Map<String, dynamic>> providers = <Map<String, dynamic>>[
    <String, dynamic>{
      'id': 'prov1',
      'display_name': 'عيادة سمايل',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    },
    <String, dynamic>{
      'id': 'prov2',
      'display_name': 'Nile Clinic',
      'provider_type': 'clinic',
      'country_code': 'EG',
      'default_currency': 'EGP',
    },
  ];

  /// The catalogue's offerings, read as the doctors list the API sends: one
  /// entry per doctor, with the branch they work at. No week is published in
  /// this shape, which is exactly what a centre whose week is not stubbed has.
  List<Map<String, dynamic>> _doctorsFromCatalogue(String providerId) {
    final Map<String, Map<String, dynamic>> byDoctor =
        <String, Map<String, dynamic>>{};
    final Map<String, dynamic> book = providerId == departmentProviderId
        ? departmentCatalogue(providerId)
        : catalogue(providerId);
    for (final Map<String, dynamic> offering
        in (book['offerings'] as List).cast<Map<String, dynamic>>()) {
      final String id = '${offering['doctor_profile_id'] ?? ''}';
      if (id.isEmpty) {
        continue;
      }
      final Map<String, dynamic> doctor = byDoctor.putIfAbsent(
        id,
        () => <String, dynamic>{
          'id': id,
          'name': offering['doctor_name'],
          'specialty': offering['doctor_specialty'],
          'photo_url': offering['photo_url'],
          'has_schedule': false,
          'branches': <Map<String, dynamic>>[],
          'next_slot': null,
          'days': <Map<String, dynamic>>[],
          'services': <Map<String, dynamic>>[],
        },
      );
      final List<Map<String, dynamic>> branches =
          doctor['branches'] as List<Map<String, dynamic>>;
      final String branchId = '${offering['branch_id'] ?? ''}';
      if (branchId.isNotEmpty &&
          !branches.any(
            (Map<String, dynamic> one) => one['branch_id'] == branchId,
          )) {
        branches.add(<String, dynamic>{
          'branch_id': branchId,
          'branch_name': offering['branch_name'],
          'timezone': 'Africa/Cairo',
          'available_count': 0,
        });
      }
    }
    return byDoctor.values.toList(growable: false);
  }

  Map<String, dynamic> catalogue(String providerId) => <String, dynamic>{
    'provider_id': providerId,
    'services': <Map<String, dynamic>>[
      <String, dynamic>{
        'id': 'svc1',
        'name_ar': skinCentre ? 'استشارة جلدية' : 'كشف أسنان',
        'name_en': skinCentre ? 'Skin consultation' : 'Dental checkup',
        'default_duration_minutes': 30,
        // The clinic's own picture for the service, as the live API sends
        // it: a path the app resolves against the host.
        if (!servicesWithoutPhoto) 'photo_url': 'services/svc1/photo?v=abc123',
      },
    ],
    'offerings': <Map<String, dynamic>>[
      <String, dynamic>{
        'id': 'off1',
        'service_id': 'svc1',
        'doctor_profile_id': 'doc1',
        'branch_id': 'br1',
        'booking_mode': 'instant',
        'duration_minutes': 30,
        'price_minor': 35000,
        'currency': 'EGP',
        'collection_policy': 'at_clinic',
        'doctor_name': 'د. هالة منصور',
        'doctor_gender': 'female',
        'doctor_specialty': skinCentre ? 'جلدية' : 'تقويم أسنان',
        'category': skinCentre ? 'جلدية' : 'كشف',
        'photo_url': 'https://example.test/hala.jpg',
        if (!servicesWithoutPhoto)
          'service_photo_url': 'services/svc1/photo?v=abc123',
        'branch_name': 'فرع مدينة نصر',
      },
      if (thirdDoctor)
        <String, dynamic>{
          'id': 'off3',
          'service_id': 'svc1',
          'doctor_profile_id': 'doc3',
          'branch_id': 'br1',
          'booking_mode': 'instant',
          'duration_minutes': 30,
          'price_minor': 35000,
          'currency': 'EGP',
          'collection_policy': 'at_clinic',
          'doctor_name': 'د. كريم عطية',
          'doctor_gender': 'male',
          'doctor_specialty': 'علاج الجذور',
          'category': 'كشف',
          'branch_name': 'فرع مدينة نصر',
        },
      if (siblingDoctor || secondBranch)
        <String, dynamic>{
          'id': 'off2',
          'service_id': 'svc1',
          'doctor_profile_id': 'doc2',
          'branch_id': secondBranch ? 'br2' : 'br1',
          'booking_mode': 'instant',
          'duration_minutes': 30,
          'price_minor': 40000,
          'currency': 'EGP',
          'collection_policy': 'at_clinic',
          'doctor_name': 'د. عمر فتحي',
          'doctor_gender': 'male',
          'doctor_specialty': 'علاج جذور',
          'category': 'كشف',
          'branch_name': secondBranch ? 'مركز المسلة' : 'فرع مدينة نصر',
        },
    ],
  };

  /// Seven departments, four doctors: the shape the client described, so a
  /// department card shows a real count.
  Map<String, dynamic> departmentCatalogue(String providerId) {
    // The department each service sits in, exactly as the API names it: the
    // centre's own words, not a slug the app has to translate.
    const List<List<String>> services = <List<String>>[
      <String>['svc-exam', 'كشف أسنان', 'Dental checkup', 'كشف', '30', '35000'],
      <String>['svc-fill', 'حشو وضرس', 'Filling', 'حشو تجميلي', '45', '45000'],
      <String>['svc-surg', 'خلع جراحي', 'Surgery', 'جراحة فم', '60', '90000'],
      <String>[
        'svc-ortho',
        'تقويم أسنان',
        'Orthodontics',
        'تقويم',
        '45',
        '60000',
      ],
      <String>['svc-cosm', 'تبييض أسنان', 'Whitening', 'تجميل', '45', '70000'],
      <String>[
        'svc-kids',
        'أسنان أطفال',
        'Kids dentistry',
        'أسنان أطفال',
        '30',
        '30000',
      ],
      <String>[
        'svc-gum',
        'علاج لثة',
        'Gum treatment',
        'أمراض لثة',
        '40',
        '40000',
      ],
    ];
    const Map<String, List<String>> work = <String, List<String>>{
      'doc1': <String>['svc-exam', 'svc-cosm'],
      'doc2': <String>['svc-exam', 'svc-fill'],
      'doc3': <String>['svc-surg', 'svc-ortho'],
      'doc4': <String>['svc-kids', 'svc-gum'],
    };
    const Map<String, String> names = <String, String>{
      'doc1': 'د. هالة منصور',
      'doc2': 'د. عمر فتحي',
      'doc3': 'د. يارا عادل',
      'doc4': 'د. نور حسن',
    };
    const Map<String, String> genders = <String, String>{
      'doc1': 'female',
      'doc2': 'male',
      'doc3': 'female',
      'doc4': 'female',
    };
    // The doctor's own general specialty, which is the one line the card
    // carries: not the services they give.
    const Map<String, String> specialties = <String, String>{
      'doc1': 'تقويم أسنان',
      'doc2': 'علاج جذور',
      'doc3': 'جراحة فم',
      'doc4': 'أسنان أطفال',
    };
    final offerings = <Map<String, dynamic>>[];
    int n = 0;
    for (final MapEntry<String, List<String>> entry in work.entries) {
      for (final String serviceId in entry.value) {
        final service = services.firstWhere(
          (List<String> s) => s[0] == serviceId,
        );
        n++;
        offerings.add(<String, dynamic>{
          'id': 'doff-$n',
          'service_id': serviceId,
          'doctor_profile_id': entry.key,
          'branch_id': 'br1',
          'booking_mode': 'instant',
          'duration_minutes': int.parse(service[4]),
          'price_minor': int.parse(service[5]),
          'currency': 'EGP',
          'collection_policy': 'at_clinic',
          'doctor_name': names[entry.key],
          'doctor_gender': genders[entry.key],
          if (!withoutDoctorSpecialty)
            'doctor_specialty': specialties[entry.key],
          if (!withoutCategories) 'category': service[3],
          'photo_url': 'https://example.test/${entry.key}.jpg',
          'branch_name': 'فرع مدينة نصر',
        });
      }
    }
    return <String, dynamic>{
      'provider_id': providerId,
      'services': <Map<String, dynamic>>[
        for (final List<String> service in services)
          <String, dynamic>{
            'id': service[0],
            'name_ar': service[1],
            'name_en': service[2],
            'category': service[3],
            'default_duration_minutes': int.parse(service[4]),
          },
      ],
      'offerings': offerings,
    };
  }

  /// A fixed future day: goldens must not change when the clock does.
  DateTime get slotDay => DateTime(2027, 3, 10, 10);

  /// When set, no service and no offering carries a category: the shape a
  /// centre has before it groups its services at all.
  bool withoutCategories = false;

  /// When set, the offerings carry no doctor_specialty: the shape a centre has
  /// before its doctors have a specialty on their record.
  bool withoutDoctorSpecialty = false;

  /// When set, the specialties route answers 500 and the tab falls back to the
  /// departments the catalogue names.
  bool failSpecialties = false;

  /// The device tokens the app registered, and the ones it took back.
  final List<String> deviceTokens = <String>[];
  final List<String> forgottenDeviceTokens = <String>[];

  /// A centre whose database genuinely holds no specialties and no services:
  /// the screens must say «لا توجد بيانات», never «حدث خطأ».
  bool emptyCentre = false;

  /// When set, the appointment it is asked for comes back as a booking that
  /// was moved to this id.
  String? replacedById;

  /// When set, the appointment comes back as one cancelled for not turning up.
  bool noShow = false;

  /// When set, the appointment comes back as a visit the doctor has written up.
  bool completed = false;

  /// When set, saving the profile answers 200 with a body the app cannot read.
  bool unreadableProfileAnswer = false;

  /// When set, the reschedule reason is the API's internal reference.
  bool internalReason = false;

  /// When set, the appointment comes back cancelled by the doctor's apology.
  bool doctorApology = false;

  /// A second doctor who gives the same service, so "another doctor" has an
  /// answer to point at. Off by default: every other test's catalogue keeps the
  /// one doctor it expects.
  bool siblingDoctor = false;

  /// The slot the last booking asked for.
  String? bookedSlotId;

  /// When set, booking an offered alternative answers 409.
  bool alternativeTaken = false;

  /// When set, the inbox carries a visit the centre cancelled.
  bool clinicCancelledNotice = false;

  /// When set, the inbox carries a 24-hour reminder.
  bool reminderNotice = false;

  /// When set, the inbox carries a message the manager wrote by hand.
  bool manualNotice = false;

  /// When set, the visit has a payment obligation in this state.
  String? obligationState;

  /// The ledger's own figures on that obligation.
  int obligationPaidMinor = 0;
  int obligationRemainingMinor = 35000;
  String? obligationPlanItemId;

  /// No plan has been set for the patient yet.
  bool emptyTreatmentPlans = false;

  /// The doctor's ask on the patient's visit, when a test wants one to read.
  String? followUpDueOn;
  String? followUpNote;

  /// `GET /me/follow-ups` fixtures: a booked follow-up, as the API writes it
  /// (UTC, no zone suffix), and the zone of the branch it was booked at.
  String? followUpBookedAt;
  String followUpZone = 'Africa/Cairo';

  /// When true the patient already has a live visit on the first day the
  /// availability offers: the one-visit-a-day rule's own case, so a test can
  /// check that the day is not offered at all. Off by default, so the picker's
  /// fixtures keep every day the API offers.
  bool bookedOnFirstOfferedDay = false;

  /// The clinic has not given its services a picture.
  bool servicesWithoutPhoto = false;

  /// A centre whose catalogue has nothing to do with teeth: one specialty, one
  /// service, both named by the centre. The app must draw them from the API
  /// alone, with no picture of its own.
  bool skinCentre = false;

  /// Two rows the server wrote after the inbox was drawn: an approval and a
  /// cancellation, carrying the facts and no sentence. A push arriving while
  /// the app is open is exactly this.
  bool lateNotices = false;

  /// The plan the doctor set: three items, one partly paid, one finished and
  /// settled, one not started.
  Map<String, dynamic> treatmentPlan() => <String, dynamic>{
    'id': 'plan1',
    'status': 'active',
    'opened_at': '2026-12-01T09:00:00+00:00',
    'notes': 'أربع جلسات على مدار شهر.',
    'doctor_name': 'د. منى فؤاد',
    'branch_name': 'فرع مدينة نصر',
    'items': <Map<String, dynamic>>[
      <String, dynamic>{
        'id': 'item1',
        'service_name': 'حشو عصب',
        'service_name_en': 'Root canal',
        'tooth_area': 'الضرس السفلي الأيمن',
        'price_minor': 35000,
        'currency': 'EGP',
        'sessions': 3,
        'status': 'in_progress',
        'appointments': <Map<String, dynamic>>[
          <String, dynamic>{
            'id': 'apt1',
            'starts_at': '2026-12-22 08:00:00',
            'status': 'confirmed',
          },
        ],
        'obligation': <String, dynamic>{
          'id': 'obl1',
          'appointment_id': 'apt1',
          'plan_item_id': 'item1',
          'amount_minor': 35000,
          'paid_minor': 15000,
          'remaining_minor': 20000,
          'currency': 'EGP',
          'state': 'partially_paid',
        },
      },
      <String, dynamic>{
        'id': 'item2',
        'service_name': 'تنظيف جير',
        'service_name_en': 'Scaling',
        'tooth_area': null,
        'price_minor': 12000,
        'currency': 'EGP',
        'sessions': 1,
        'status': 'planned',
        'appointments': <Map<String, dynamic>>[],
        'obligation': null,
      },
      <String, dynamic>{
        'id': 'item3',
        'service_name': 'خلع ضرس',
        'service_name_en': 'Extraction',
        'tooth_area': 'ضرس العقل',
        'price_minor': 20000,
        'currency': 'EGP',
        'sessions': 1,
        'status': 'completed',
        'appointments': <Map<String, dynamic>>[
          <String, dynamic>{
            'id': 'apt0',
            'starts_at': '2026-12-05 10:00:00',
            'status': 'completed',
          },
        ],
        'obligation': <String, dynamic>{
          'id': 'obl3',
          'appointment_id': 'apt0',
          'plan_item_id': 'item3',
          'amount_minor': 20000,
          'paid_minor': 20000,
          'remaining_minor': 0,
          'currency': 'EGP',
          'state': 'paid',
        },
      },
    ],
  };

  Map<String, dynamic> appointment({
    String status = 'confirmed',
    bool past = false,
    String? id,
    DateTime? start,
    String? doctorName,
    // The day the doctor asked the patient back, when the test wants one on
    // the visit: the app's «المتابعة» reads it off the visit itself.
    String? followUpDueOn,
    String? followUpNote,
  }) {
    final when = start ??
        (past
            ? DateTime(2026, 12, 11, 10)
            : (bookedOnFirstOfferedDay
                  ? slotDay
                  : slotDay.add(const Duration(days: 20))));
    return <String, dynamic>{
      'id': id ?? (past ? 'appt-past' : 'appt1'),
      'provider_id': 'prov1',
      'branch_id': 'br1',
      'doctor_profile_id': 'doc1',
      'offering_id': 'off1',
      'status': status,
      'starts_at': when.toUtc().toIso8601String(),
      'ends_at': when
          .add(const Duration(minutes: 30))
          .toUtc()
          .toIso8601String(),
      'duration_minutes': 30,
      'price_minor': 35000,
      'currency': 'EGP',
      'booking_reference': past ? 'BK-PAST' : 'BK-1001',
      'has_medical_record': past,
      if (followUpDueOn != null)
        'follow_up': <String, Object?>{
          'due_on': followUpDueOn,
          'state': 'pending',
          'note': followUpNote,
        },
      if (doctorApology) ...<String, Object?>{
        'status': 'cancelled',
        'cancel_reason': 'doctor_apology',
        // The centre's own sentence, as the doctor wrote it — the app shows it
        // exactly as it arrives and invents nothing.
        'cancel_reason_note': 'اعتذر الطبيب عن باقي اليوم من الساعة ٥ مساءً.',
        'cancel_reason_note_ar':
            'اعتذر الطبيب عن باقي اليوم من الساعة ٥ مساءً.',
        'cancel_reason_note_en':
            'The doctor apologised for the rest of the day from 5 pm.',
        'cancelled_at': '2026-12-20T09:00:00Z',
        'payment_status': 'void',
      },
      if (replacedById != null)
        'reschedule_deadline_at': '2027-03-11T06:00:00Z',
      'doctor_name': doctorName ?? 'د. منى فؤاد',
      'doctor_specialty': 'تقويم أسنان',
      'doctor_photo_url': 'doctors/photo-1.jpg',
      'doctor_avatar_url': 'doctors/photo-1.jpg',
      'rescheduled_from_id': null,
      if (replacedById != null) 'replaced_by_id': replacedById,
      if (replacedById != null) 'rescheduled_to_at': '2027-03-12T08:00:00Z',
      if (replacedById != null)
        'reschedule_reason': internalReason
            ? 'appt1:rescheduled_to-2026-12-20T10:53:00Z'
            : 'الطبيب عنده حالة طارئة',
      if (replacedById != null) 'grace_minutes': 15,
    };
  }

  Future<http.Response> _handle(http.Request request) async {
    requestedPaths.add('${request.method} ${request.url.path}');

    if (offline) {
      throw http.ClientException('offline');
    }

    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request.method == 'POST' && path == '/auth/patient/code') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      phone = '${body['phone']}'.startsWith('+')
          ? '${body['phone']}'
          : '+20${body['phone']}';
      if (refuseCodeWith != null) {
        return _json(<String, dynamic>{
          'message': 'The code could not be sent.',
          'reason': refuseCodeWith,
        }, refuseCodeStatus);
      }
      return _json(<String, dynamic>{
        'phone': phone,
        'expires_in': 300,
        'resend_after': 60,
        // Production's shape: the API never reports delivery on this route, so
        // `sent` is false for every request and the app must not read it as a
        // verdict on the number.
        'sent': false,
        'code': code,
      });
    }
    if (request.method == 'GET' && path == '/auth/patient/delivery-status') {
      if (deliveryStatus == null) {
        return _json(<String, dynamic>{'message': 'not found'}, 404);
      }
      return _json(<String, dynamic>{
        'status': deliveryStatus,
        if (deliveryReason != null) 'reason': deliveryReason,
      });
    }
    if (request.method == 'POST' && path == '/auth/patient/login') {
      if (refuseLoginWith != null) {
        return _json(<String, dynamic>{
          'reason': refuseLoginWith,
          'message': 'refused',
        }, refuseLoginWith == 'staff_account' ? 403 : 422);
      }
    }
    if (request.method == 'POST' && path == '/auth/patient/verify') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      if ('${body['code']}' != code) {
        return _json(<String, dynamic>{
          'message': 'The given data was invalid.',
          'errors': <String, dynamic>{
            'code': <String>['code_invalid'],
          },
        }, 422);
      }
      return _json(<String, dynamic>{
        'token': 'patient-token',
        'user': <String, dynamic>{
          'id': 'u1',
          'name': 'Mahmoud Ramadan',
          'phone': phone,
        },
        'patient': <String, dynamic>{
          'id': 'p1',
          'display_name': 'Mahmoud Ramadan',
        },
      });
    }
    if (path == '/platform/providers') {
      if (!platformAdmin) {
        return _json(<String, dynamic>{'message': 'Forbidden.'}, 403);
      }
      return _json(<String, dynamic>{
        'data': <Map<String, dynamic>>[],
        'meta': <String, dynamic>{},
      });
    }
    if (path == '/me/memberships') {
      return _json(<String, dynamic>{'data': memberships});
    }
    if (path == '/me/doctor/appointments') {
      if (doctorAgendaMissing) {
        return _json(<String, dynamic>{'message': 'Not found.'}, 404);
      }
      return _json(<String, dynamic>{
        'data': <Map<String, dynamic>>[
          <String, dynamic>{
            'id': 'appt1',
            'status': 'confirmed',
            'starts_at': slotDay.toUtc().toIso8601String(),
            'ends_at': slotDay
                .add(const Duration(minutes: 30))
                .toUtc()
                .toIso8601String(),
            'patient_name': 'Sara Adel',
            'service_name': 'كشف أسنان',
            'branch_name': 'فرع مدينة نصر',
            'booking_reference': 'BK-1001',
            'can_confirm': true,
          },
        ],
      });
    }
    if (request.method == 'POST' &&
        path.startsWith('/me/doctor/appointments/')) {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      final action = '${body['action']}';
      doctorActions.add(action);
      if (action != 'check-in' && action != 'no-show') {
        return _json(<String, dynamic>{
          'message': 'The given data was invalid.',
          'errors': <String, dynamic>{
            'action': <String>['invalid_action'],
          },
        }, 422);
      }
      if (refuseNoShow && action == 'no-show') {
        return _json(<String, dynamic>{'reason': 'no_show_too_early'}, 409);
      }
      return _json(<String, dynamic>{
        'appointment': <String, dynamic>{
          'id': 'appt1',
          'status': action == 'no-show' ? 'no_show' : 'checked_in',
          'action': action,
        },
      });
    }
    if (!hasPatientRecord && path == '/patient/profile') {
      return _json(<String, dynamic>{
        'reason': 'patient_profile_not_found',
      }, 404);
    }
    if (!hasPatientRecord && path == '/me/patient') {
      return _json(<String, dynamic>{
        'reason': 'patient_profile_not_found',
      }, 404);
    }
    // The photo contract: one file in, its address out.
    if (path == '/auth/patient/photo' && request.method == 'POST') {
      photoUploads++;
      uploadedPhotoUrl =
          'https://cdn.example.test/patient/'
          'photo-$photoUploads.jpg';
      if (photoInProfile) {
        patient['photo_url'] = uploadedPhotoUrl;
        user['photo_url'] = uploadedPhotoUrl;
      }
      return _json(<String, dynamic>{'photo_url': uploadedPhotoUrl}, 201);
    }
    if (path == '/auth/patient/photo' && request.method == 'DELETE') {
      patient['photo_url'] = null;
      user['photo_url'] = null;
      return _json(<String, dynamic>{'photo_url': null});
    }
    if (path == '/me/medical-file' && request.method == 'GET') {
      return _json(<String, dynamic>{
        'patient': <String, dynamic>{'id': 'p1', 'name': 'Mahmoud Ramadan'},
        'profile': medicalProfile,
        'visits': medicalVisits,
      });
    }
    if (path == '/me/medical-file/profile' && request.method == 'PUT') {
      final Map<String, dynamic> body =
          jsonDecode(request.body) as Map<String, dynamic>;
      // What the API stores is what it answers with, and the next GET reads it
      // back: the screen draws the saved copy, not what was typed.
      medicalProfile = <String, dynamic>{
        'blood_group': body['blood_group'],
        'allergies': body['allergies'] ?? <String>[],
        'chronic_conditions': body['chronic_conditions'] ?? <String>[],
        'current_medications': body['current_medications'] ?? <String>[],
        'emergency_contact_name': body['emergency_contact_name'],
        'emergency_contact_phone': body['emergency_contact_phone'],
      };
      lastMedicalProfilePut = body;
      return _json(<String, dynamic>{'profile': medicalProfile});
    }
    if (path == '/patient/profile' && request.method == 'GET') {
      return _json(<String, dynamic>{
        'user': user,
        'patient': profilePatient(),
      });
    }
    if (path == '/patient/profile' && request.method == 'PATCH') {
      lastProfilePatch = jsonDecode(request.body) as Map<String, dynamic>;
      if (lastProfilePatch!.containsKey('display_name')) {
        patient['display_name'] = lastProfilePatch!['display_name'];
      }
      if (lastProfilePatch!.containsKey('email')) {
        patient['email'] = lastProfilePatch!['email'];
      }
      if (lastProfilePatch!.containsKey('phone')) {
        patient['phone'] = lastProfilePatch!['phone'];
      }
      if (lastProfilePatch!.containsKey('date_of_birth')) {
        patient['date_of_birth'] = lastProfilePatch!['date_of_birth'];
      }
      if (unreadableProfileAnswer) {
        return _json(<String, dynamic>{'saved': true});
      }
      return _json(<String, dynamic>{
        'user': user,
        'patient': profilePatient(),
      });
    }
    if (request.method == 'POST' && path == '/auth/patient/login') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      if ('${body['password']}' != 'password1234') {
        return _json(<String, dynamic>{
          'reason': 'credentials_invalid',
          'message': 'The mobile number or the password is incorrect.',
        }, 422);
      }
      return _json(<String, dynamic>{
        'token': 'test-token',
        'user': <String, dynamic>{
          'id': 'u1',
          'name': 'Mahmoud Ramadan',
          'phone': '${body['phone']}',
        },
        'patient': <String, dynamic>{
          'id': 'p1',
          'display_name': 'Mahmoud Ramadan',
        },
      });
    }
    if (request.method == 'POST' && path == '/auth/patient/register') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      lastRegisterBody = body;
      // The live API asks for the birth date at sign-up; a client that forgets
      // it is refused exactly like this.
      if (registerRefusesField != null) {
        return _json(<String, dynamic>{
          'message': 'The ${registerRefusesField} field is required.',
          'errors': <String, dynamic>{
            registerRefusesField!: <String>[
              'The ${registerRefusesField} field is required.',
            ],
          },
        }, 422);
      }
      if (!body.containsKey('birthdate') ||
          '${body['birthdate'] ?? ''}'.isEmpty) {
        return _json(<String, dynamic>{
          'message': 'The birthdate field is required.',
          'errors': <String, dynamic>{
            'birthdate': <String>['The birthdate field is required.'],
          },
        }, 422);
      }
      if (refuseRegisterWith != null) {
        return _json(<String, dynamic>{
          'reason': refuseRegisterWith,
          'message': 'The registration was refused.',
        }, refuseRegisterStatus);
      }
      if ('${body['phone']}' == '+201000000000') {
        return _json(<String, dynamic>{
          'reason': 'phone_taken',
          'message': 'This mobile number already has an account.',
        }, 422);
      }
      registeredName = '${body['name']}';
      registeredPhone = '${body['phone']}';
      lastRegisterBody = body;
      return _json(<String, dynamic>{
        'phone': registeredPhone,
        'expires_at': DateTime.now()
            .toUtc()
            .add(const Duration(minutes: 5))
            .toIso8601String(),
        'sent': true,
      }, 202);
    }
    if (request.method == 'POST' && path == '/auth/patient/register/verify') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      if (refuseVerifyWith != null) {
        return _json(<String, dynamic>{
          'reason': refuseVerifyWith,
          'message': 'The registration was refused.',
        }, refuseVerifyStatus);
      }
      if ('${body['code']}' != registrationCode) {
        return _json(<String, dynamic>{
          'reason': 'code_invalid',
          'message': 'That code is not right.',
        }, 422);
      }
      return _json(<String, dynamic>{
        'token': 'test-token',
        'user': <String, dynamic>{
          'id': 'u2',
          'name': registeredName ?? 'Nour Hassan',
          'phone': '${body['phone']}',
        },
        'patient': <String, dynamic>{
          'id': 'p2',
          'display_name': registeredName ?? 'Nour Hassan',
        },
      }, 201);
    }
    if (request.method == 'POST' && path == '/auth/token') {
      return _json(<String, dynamic>{
        'user': user,
        'token': 'test-token',
        'token_type': 'Bearer',
      });
    }
    if (request.method == 'POST' && path == '/auth/register') {
      return _json(<String, dynamic>{'user': user, 'token': 'test-token'}, 201);
    }
    if (request.method == 'POST' && path == '/auth/logout') {
      return _json(<String, dynamic>{'status': 'signed_out'});
    }
    if (path == '/auth/me') {
      return _json(<String, dynamic>{'user': user});
    }
    if (path == '/me/patient') {
      return _json(<String, dynamic>{'patient': patient});
    }
    if (path.startsWith('/marketplace/providers/') &&
        path.endsWith('/doctors')) {
      final String providerId = path.split('/')[3];
      return _json(<String, dynamic>{
        'provider_id': providerId,
        'from': request.url.queryParameters['from'],
        'to': request.url.queryParameters['to'],
        // A test that cares about the week stubs the list; one that does not
        // gets the centre's own catalogue as its doctors, which is the same
        // set the app has always drawn them from.
        'doctors': doctorsList.isEmpty
            ? _doctorsFromCatalogue(providerId)
            : doctorsList,
      });
    }
    if (path.startsWith('/marketplace/providers/') &&
        path.endsWith('/branches')) {
      return _json(<String, dynamic>{
        'data': branchesJson ?? const <Map<String, dynamic>>[],
      });
    }
    if (path.startsWith('/marketplace/providers/') &&
        path.endsWith('/banners')) {
      if (failBanners) {
        return _json(<String, dynamic>{'message': 'Server Error'}, 500);
      }
      return _json(
        bannersJson ??
            <String, dynamic>{
              'provider_id': path.split('/')[3],
              'enabled': true,
              'banners': <Map<String, dynamic>>[],
            },
      );
    }
    if (path.startsWith('/marketplace/doctors/')) {
      return _json(
        doctorWeekJson ?? <String, dynamic>{'id': path.split('/').last},
      );
    }
    if (path == '/marketplace/providers') {
      return _json(<String, dynamic>{
        'data': providers,
        'meta': <String, dynamic>{
          'total': providers.length,
          'per_page': 50,
          'current_page': 1,
          'last_page': 1,
        },
      });
    }
    if (path.startsWith('/marketplace/providers/') &&
        path.endsWith('/specialties')) {
      if (specialtyRows != null) {
        return _json(<String, dynamic>{'data': specialtyRows});
      }
      if (failSpecialties) {
        return _json(<String, dynamic>{'message': 'Server Error'}, 500);
      }
      if (emptyCentre) {
        return _json(<String, dynamic>{'data': <Map<String, dynamic>>[]});
      }
      if (skinCentre) {
        return _json(<String, dynamic>{
          'data': <Map<String, dynamic>>[
            <String, dynamic>{
              'id': 'spec-skin',
              'name': 'جلدية',
              'sort_order': 1,
              'doctors_count': 1,
            },
          ],
        });
      }
      // The shape the live API answers with: the centre's own specialty names,
      // their order, and how many doctors are reachable in each. «تقويم» has
      // nobody reachable, so the tab must leave it out.
      return _json(<String, dynamic>{
        'data': <Map<String, dynamic>>[
          <String, dynamic>{
            'id': 'spec-ortho-doc',
            'name': 'تقويم أسنان',
            'sort_order': 1,
            'doctors_count': 1,
            // The manager set a picture for this one on the console.
            'photo_url': 'specialties/spec-ortho-doc/photo?v=abc123',
          },
          <String, dynamic>{
            'id': 'spec-ortho',
            'name': 'تقويم',
            'sort_order': 2,
            'doctors_count': 0,
          },
          <String, dynamic>{
            'id': 'spec-root',
            'name': 'علاج جذور',
            'sort_order': 3,
            'doctors_count': 1,
          },
          <String, dynamic>{
            'id': 'spec-surg',
            'name': 'جراحة فم',
            'sort_order': 4,
            'doctors_count': 1,
          },
          <String, dynamic>{
            'id': 'spec-kids',
            'name': 'أسنان أطفال',
            'sort_order': 5,
            'doctors_count': 1,
          },
        ],
      });
    }
    if (path.startsWith('/marketplace/providers/') &&
        path.endsWith('/offerings')) {
      final providerId = path.split('/')[3];
      if (emptyCentre) {
        // A centre whose database holds nothing: the catalogue answers, and
        // answers with nothing. That is a fact, not a failure.
        return _json(<String, dynamic>{
          'provider_id': providerId,
          'services': <Map<String, dynamic>>[],
          'offerings': <Map<String, dynamic>>[],
        });
      }
      return _json(
        providerId == departmentProviderId
            ? departmentCatalogue(providerId)
            : catalogue(providerId),
      );
    }
    if (path.startsWith('/marketplace/providers/') &&
        path.endsWith('/categories')) {
      if (failCategories) {
        return _json(<String, dynamic>{'message': 'Server Error'}, 500);
      }
      if (emptyCentre) {
        return _json(<String, dynamic>{'data': <Map<String, dynamic>>[]});
      }
      // The shape the live API answers with: an Arabic name, an order and how
      // many services sit under it. No English name, no picture.
      return _json(<String, dynamic>{
        'data': <Map<String, dynamic>>[
          for (final MapEntry<int, String> row in <int, String>{
            1: 'تقويم',
            2: 'جراحة فم',
            3: 'علاج جذور',
            4: 'تركيبات',
            5: 'أسنان أطفال',
            6: 'أمراض لثة',
            7: 'حشو تجميلي',
          }.entries)
            <String, dynamic>{
              'id': 'cat-${row.key}',
              'name': row.value,
              'sort_order': row.key,
              'services_count': 2,
            },
        ],
      });
    }
    if (path.startsWith('/marketplace/offerings/') &&
        path.endsWith('/availability')) {
      if (refuseAvailabilityForPhone) {
        return _json(<String, dynamic>{
          'message': 'تأكد رقم الهاتف الأول قبل الحجز',
          'reason': 'phone_unverified',
        }, 403);
      }
      final offeringId = path.split('/')[3];
      final start = slotDay;
      if (availabilityByOffering.containsKey(offeringId)) {
        return _json(<String, dynamic>{
          'offering_id': offeringId,
          'doctor_name': 'د. هالة منصور',
          'timezone': 'Africa/Cairo',
          'from': request.url.queryParameters['from'],
          'to': request.url.queryParameters['to'],
          'has_schedule': true,
          'slots': availabilityByOffering[offeringId],
          'taken': <Map<String, dynamic>>[],
        });
      }
      if (availabilitySlots != null) {
        return _json(<String, dynamic>{
          'offering_id': offeringId,
          'doctor_name': 'د. سارة سعيد',
          'branch_id': 'br1',
          'branch_name': 'مركز طامية',
          'timezone': 'Africa/Cairo',
          'from': request.url.queryParameters['from'],
          'to': request.url.queryParameters['to'],
          'has_schedule': true,
          'slots': availabilitySlots,
          'taken': availabilityTaken,
        });
      }
      if (emptyOfferings.contains(offeringId)) {
        return _json(<String, dynamic>{
          'offering_id': offeringId,
          'doctor_name': 'د. هالة منصور',
          'branch_id': 'br1',
          'branch_name': 'فرع مدينة نصر',
          'timezone': 'Africa/Cairo',
          'from': '2027-03-10',
          'to': '2027-03-24',
          'slots': <Map<String, dynamic>>[],
        });
      }
      return _json(<String, dynamic>{
        'offering_id': offeringId,
        'doctor_name': 'د. هالة منصور',
        'branch_id': 'br1',
        'branch_name': 'فرع مدينة نصر',
        'timezone': 'Africa/Cairo',
        'from': '2027-03-10',
        'to': '2027-03-24',
        // Six days with something free, and nothing on the days between them:
        // the screen shows only the days it can book on.
        'slots': <Map<String, dynamic>>[
          for (final MapEntry<int, List<int>> day in <int, List<int>>{
            0: <int>[
              0,
              30,
              60,
              90,
              120,
              150,
              210,
              240,
              270,
              300,
              330,
              360,
              390,
              420,
            ],
            2: <int>[0, 30, 60, 150, 210],
            3: <int>[0, 240],
            5: <int>[0, 30, 90, 150, 210, 270, 330],
            7: <int>[0, 60, 120, 180],
            8: <int>[0, 30, 120],
          }.entries)
            for (final int minute in day.value)
              <String, dynamic>{
                'id': 'slot-${day.key}-$minute',
                'starts_at': start
                    .add(Duration(days: day.key, minutes: minute))
                    .toUtc()
                    .toIso8601String(),
                'ends_at': start
                    .add(Duration(days: day.key, minutes: minute + 30))
                    .toUtc()
                    .toIso8601String(),
                'status': 'available',
              },
        ],
        // The rest of the day, with its own state: a booked time is drawn grey
        // and cannot be taken, and a time the doctor is not working is not
        // drawn at all.
        'unavailable_slots': <Map<String, dynamic>>[
          <String, dynamic>{
            'id': 'slot-0-180',
            'starts_at': start
                .add(const Duration(days: 0, minutes: 180))
                .toUtc()
                .toIso8601String(),
            'ends_at': start
                .add(const Duration(days: 0, minutes: 210))
                .toUtc()
                .toIso8601String(),
            'state': 'booked',
            'reason': 'booked',
          },
          <String, dynamic>{
            'id': 'slot-0-45',
            'starts_at': start
                .add(const Duration(days: 0, minutes: 45))
                .toUtc()
                .toIso8601String(),
            'ends_at': start
                .add(const Duration(days: 0, minutes: 75))
                .toUtc()
                .toIso8601String(),
            'state': 'unavailable',
            'reason': 'outside_schedule',
          },
        ],
      });
    }
    if (path == '/me/treatment-plans') {
      return _json(<String, dynamic>{
        'data': emptyTreatmentPlans
            ? <Map<String, dynamic>>[]
            : <Map<String, dynamic>>[treatmentPlan()],
      });
    }
    if (path == '/me/follow-ups') {
      final String? due = followUpDueOn;
      final String? bookedAt = followUpBookedAt;
      final List<Map<String, dynamic>> rows = <Map<String, dynamic>>[
        if (due != null)
          <String, dynamic>{
            'id': 'fu-pending',
            'state': 'pending',
            'due_on': due,
            'note': followUpNote,
            'doctor_name': 'د. منى فؤاد',
            'provider_name': 'مركز إتقان لطب الأسنان',
            'asked_appointment_id': 'appt1',
            'booked_appointment_id': null,
            'booked_starts_at': null,
            'branch_timezone': followUpZone,
          },
        if (bookedAt != null)
          <String, dynamic>{
            'id': 'fu-booked',
            'state': 'booked',
            'due_on': bookedAt.split(' ').first,
            'note': null,
            'doctor_name': 'د. عمر فتحي',
            'provider_name': 'مركز إتقان لطب الأسنان',
            'asked_appointment_id': 'appt-past',
            'booked_appointment_id': 'appt-booked',
            'booked_starts_at': bookedAt,
            'branch_timezone': followUpZone,
          },
      ];
      return _json(<String, dynamic>{
        'data': rows,
        'meta': <String, dynamic>{'total': rows.length},
      });
    }

    if (path == '/me/appointments') {
      final past = request.url.queryParameters['scope'] == 'past';
      if (emptyBookings) {
        return _json(<String, dynamic>{
          'data': <Map<String, dynamic>>[],
          'meta': <String, dynamic>{
            'total': 0,
            'per_page': 50,
            'current_page': 1,
            'last_page': 1,
          },
        });
      }
      if (!past && upcomingCount > 1) {
        const List<String> doctors = <String>[
          'د. منى فؤاد',
          'د. عمر فتحي',
          'د. يارا عادل',
          'د. نور حسن',
          'د. هالة منصور',
        ];
        final List<Map<String, dynamic>> many = <Map<String, dynamic>>[
          for (int i = 0; i < upcomingCount; i++)
            appointment(
              id: 'appt${i + 1}',
              start: slotDay.add(Duration(days: i)),
              doctorName: doctors[i % doctors.length],
            ),
        ];
        return _json(<String, dynamic>{
          'data': many,
          'meta': <String, dynamic>{
            'total': many.length,
            'per_page': 50,
            'current_page': 1,
            'last_page': 1,
          },
        });
      }
      return _json(<String, dynamic>{
        'data': <Map<String, dynamic>>[
          // The follow-up rides on the upcoming visit only: a real API puts a
          // visit in one scope, so the same ask cannot answer twice.
          appointment(
            past: past,
            followUpDueOn: past ? null : followUpDueOn,
            followUpNote: past ? null : followUpNote,
          ),
        ],
        'meta': <String, dynamic>{
          'total': 1,
          'per_page': 50,
          'current_page': 1,
          'last_page': 1,
        },
      });
    }
    if (path.startsWith('/me/appointments/') && path.endsWith('/obligation')) {
      if (obligationState == null) {
        return _json(<String, dynamic>{'message': 'Not found'}, 404);
      }
      return _json(<String, dynamic>{
        'obligation': <String, dynamic>{
          'id': 'obl1',
          'appointment_id': path.split('/')[3],
          'plan_item_id': obligationPlanItemId,
          'amount_minor': 35000,
          // A settled visit carries its own figures, whatever the test set.
          'paid_minor': obligationState == 'paid' ? 35000 : obligationPaidMinor,
          'remaining_minor':
              obligationState == 'paid' || obligationState == 'void'
              ? 0
              : obligationRemainingMinor,
          'currency': 'EGP',
          'collection_policy': 'at_clinic',
          'state': obligationState,
        },
      });
    }
    if (path.startsWith('/me/appointments/') &&
        path.endsWith('/alternatives')) {
      return _json(<String, dynamic>{
        'same_doctor': <Map<String, dynamic>>[
          <String, dynamic>{
            'slot_id': 'alt-same-1',
            'offering_id': 'off1',
            'doctor_profile_id': 'doc1',
            'doctor_name': 'د. منى فؤاد',
            'doctor_specialty': 'تقويم أسنان',
            'doctor_photo_url': 'doctors/photo-1.jpg',
            'branch_id': 'br1',
            'branch_name': 'فرع مدينة نصر',
            'service_name': 'أسنان',
            'starts_at': '2026-12-22T08:30:00Z',
            'price_minor': 35000,
            'currency': 'EGP',
          },
        ],
        'other_doctor': <Map<String, dynamic>>[
          <String, dynamic>{
            'slot_id': 'alt-other-1',
            'offering_id': 'off2',
            'doctor_profile_id': 'doc2',
            'doctor_name': 'د. يوسف فتحي',
            'doctor_specialty': 'علاج جذور',
            'doctor_photo_url': null,
            'branch_id': 'br1',
            'branch_name': 'فرع مدينة النصر',
            'service_name': 'أسنان',
            'starts_at': '2026-12-23T11:00:00Z',
            'price_minor': 40000,
            'currency': 'EGP',
          },
        ],
      });
    }
    if (path.startsWith('/me/appointments/') && path.endsWith('/orders')) {
      final id = path.split('/')[3];
      if (id != 'appt-past' && !(completed && id == 'appt-done')) {
        return _json(<String, dynamic>{'data': <Map<String, dynamic>>[]});
      }
      return _json(<String, dynamic>{
        'data': <Map<String, dynamic>>[
          <String, dynamic>{
            'id': 'ord1',
            'appointment_id': id,
            'type': 'imaging',
            'title': 'أشعة بانوراما',
            'notes': 'قبل تركيب الحشوة الدائمة.',
            'status': 'completed',
            'visible_to_patient': true,
            'ordered_by': 'u2',
            'created_at': '2026-12-11T10:20:00+00:00',
            'completed_at': '2026-12-11T11:40:00+00:00',
          },
          <String, dynamic>{
            'id': 'ord2',
            'appointment_id': id,
            'type': 'lab',
            'title': 'تحليل سكر صائم',
            'notes': null,
            'status': 'requested',
            'visible_to_patient': true,
            'ordered_by': 'u2',
            'created_at': '2026-12-11T10:25:00+00:00',
            'completed_at': null,
          },
        ],
      });
    }
    if (path.startsWith('/me/appointments/') &&
        path.endsWith('/medical-record/attachments')) {
      final id = path.split('/')[3];
      if (id != 'appt-past' && id != 'appt-done') {
        return _json(<String, dynamic>{
          'reason': 'medical_record_not_found',
        }, 404);
      }
      return _json(<String, dynamic>{
        'data': <Map<String, dynamic>>[
          <String, dynamic>{
            'id': 'att1',
            'filename': 'أشعة بانوراما.pdf',
            'mime_type': 'application/pdf',
            'kind': 'imaging',
            'byte_size': 248000,
            'checksum_sha256': 'abc',
            'uploaded_by_user_id': 'u2',
            'created_at': '2026-12-11T10:35:00+00:00',
            'download_url': 'https://files.example.test/att1?signature=xyz',
          },
          <String, dynamic>{
            'id': 'att2',
            'filename': 'الضرس-بعد-الحشو.jpg',
            'mime_type': 'image/jpeg',
            'kind': 'other',
            'byte_size': 1342177,
            'checksum_sha256': 'def',
            'uploaded_by_user_id': 'u2',
            'created_at': '2026-12-11T10:36:00+00:00',
            'download_url': 'https://files.example.test/att2?signature=xyz',
          },
          // Sent last but shown before the photo: a lab result belongs above the
          // files that are just files, whatever order they were uploaded in.
          <String, dynamic>{
            'id': 'att3',
            'filename': 'تحليل دم.pdf',
            'mime_type': 'application/pdf',
            'kind': 'lab',
            'byte_size': 96000,
            'checksum_sha256': 'ghi',
            'uploaded_by_user_id': 'u2',
            'created_at': '2026-12-11T10:37:00+00:00',
            'download_url': 'https://files.example.test/att3?signature=xyz',
          },
        ],
      });
    }
    if (path.endsWith('/medical-record')) {
      final id = path.split('/')[3];
      if (id != 'appt-past' && !(completed && id == 'appt-done')) {
        return _json(<String, dynamic>{
          'reason': 'medical_record_not_found',
        }, 404);
      }
      return _json(<String, dynamic>{
        'appointment_id': id,
        'current': <String, dynamic>{
          'id': 'rec2',
          'appointment_id': id,
          'diagnosis': 'تسوس بسيط في الضرس السفلي',
          'notes': 'تنظيف وحشوة، ومتابعة بعد أسبوعين.',
          'created_at': '2026-12-11T10:30:00+00:00',
          'corrects_record_id': 'rec1',
        },
        'records': <Map<String, dynamic>>[
          <String, dynamic>{
            'id': 'rec1',
            'appointment_id': id,
            'diagnosis': 'تسوس',
            'notes': 'تنظيف.',
            'created_at': '2026-12-11T10:00:00+00:00',
            'corrects_record_id': null,
          },
          <String, dynamic>{
            'id': 'rec2',
            'appointment_id': id,
            'diagnosis': 'تسوس بسيط في الضرس السفلي',
            'notes': 'تنظيف وحشوة، ومتابعة بعد أسبوعين.',
            'created_at': '2026-12-11T10:30:00+00:00',
            'corrects_record_id': 'rec1',
          },
        ],
      });
    }
    if (path.startsWith('/me/appointments/') &&
        path.endsWith('/medical-record')) {
      return _json(<String, dynamic>{
        'reason': 'medical_record_not_found',
      }, 404);
    }
    if (path.startsWith('/me/appointments/')) {
      final id = path.split('/').last;
      return _json(<String, dynamic>{
        'appointment': appointment(
          id: id,
          past: id == 'appt-past' || id == 'appt-done',
          status:
              appointmentStatus ??
              (completed
                  ? 'completed'
                  : noShow
                  ? 'no_show'
                  : replacedById == null
                  ? 'confirmed'
                  : 'rescheduled'),
        ),
      });
    }
    if (request.method == 'POST' && path == '/appointments') {
      bookedSlotId = (jsonDecode(
        request.body,
      ) as Map<String, dynamic>)['slot_id']?.toString();
      if (alternativeTaken && (bookedSlotId ?? '').startsWith('alt-')) {
        return _json(<String, dynamic>{'reason': 'slot_already_reserved'}, 409);
      }
      if (refuseBookingSameDay) {
        return _json(<String, dynamic>{
          'message': 'You already have an appointment on this day.',
          'reason': 'already_booked_that_day',
        }, 409);
      }
      if (refuseBookingSlotTaken) {
        return _json(<String, dynamic>{
          'message': 'That slot was just taken.',
          'reason': 'slot_already_reserved',
        }, 409);
      }
      if (refuseBookingForPhone) {
        return _json(<String, dynamic>{
          'message': 'تأكد رقم الهاتف الأول قبل الحجز',
          'reason': 'phone_unverified',
        }, 403);
      }
      final key = request.headers['Idempotency-Key'];
      if (key != null) {
        idempotencyKeys.add(key);
      }
      bookings += 1;
      return _json(<String, dynamic>{
        'status': 'confirmed',
        'appointment_id': 'appt1',
        'booking_reference': 'BK-1001',
      }, 201);
    }
    if (request.method == 'POST' && path.endsWith('/cancel')) {
      cancelCalls += 1;
      if (refuseCancel) {
        return _json(<String, dynamic>{
          'status': 'refused',
          'reason': 'cancellation_window_closed',
        }, 422);
      }
      return _json(<String, dynamic>{'status': 'cancelled'});
    }
    if (path == '/me/notifications') {
      final page =
          int.tryParse(request.url.queryParameters['page'] ?? '1') ?? 1;
      final first = <Map<String, dynamic>>[
        if (lateNotices) ...<Map<String, dynamic>>[
          <String, dynamic>{
            'id': 'n-late-1',
            'event_type': 'appointment.approved',
            'payload': <String, dynamic>{
              'status': 'confirmed',
              'appointment_id': 'appt1',
              'booking_reference': 'BK-1001',
              'starts_at': '2026-12-28 08:00:00.000000',
              'doctor_name': 'د. هالة منصور',
            },
            'read_at': null,
            'created_at': '2026-12-27T09:22:08+00:00',
          },
          <String, dynamic>{
            'id': 'n-late-2',
            'event_type': 'appointment.cancelled',
            'payload': <String, dynamic>{
              'status': 'cancelled_by_provider',
              'appointment_id': 'appt1',
              'booking_reference': 'BK-1001',
              'starts_at': '2026-12-28 08:00:00.000000',
              'doctor_name': 'د. هالة منصور',
            },
            'read_at': null,
            'created_at': '2026-12-27T09:25:58+00:00',
          },
        ],
        if (manualNotice)
          <String, dynamic>{
            'id': 'n7',
            'event_type': 'message.manual',
            'payload': <String, dynamic>{
              'title': 'المركز هيكون مقفول يوم ٦ يناير',
              'body': 'بسبب الصيانة. أي موعد في اليوم ده هيتأجل تلقائيًا.',
              'appointment_id': null,
            },
            'read_at': null,
            'created_at': '2026-12-18T21:00:00+00:00',
          },
        if (reminderNotice)
          <String, dynamic>{
            'id': 'n8',
            'event_type': 'appointment.reminder',
            'payload': <String, dynamic>{
              'appointment_id': 'appt1',
              'booking_reference': 'BK-1001',
              'status': 'confirmed',
              'starts_at': '2027-03-10T08:00:00Z',
              'ends_at': '2027-03-10T08:30:00Z',
              'hours_before': 24,
              'branch_name': 'فرع مدينة نصر',
              'doctor_name': 'د. منى فؤاد',
            },
            'read_at': null,
            'created_at': '2026-12-18T20:00:00+00:00',
          },
        if (clinicCancelledNotice)
          <String, dynamic>{
            'id': 'n9',
            'event_type': 'appointment.cancelled',
            'payload': <String, dynamic>{
              'appointment_id': 'appt1',
              'status': 'cancelled_by_provider',
              'starts_at': '2027-03-10T08:00:00Z',
            },
            'read_at': null,
            'created_at': '2026-12-18T19:00:00+00:00',
          },
        <String, dynamic>{
          'id': 'n1',
          'event_type': 'appointment.reminder_24h',
          'title_ar': 'تذكير بموعدك',
          'title_en': 'A reminder of your visit',
          'body_ar': 'موعدك في مركز إتقان غدًا الساعة ١٠ صباحًا.',
          'body_en': 'Your visit at Itqan is tomorrow at 10 am.',
          'appointment_id': 'appt1',
          'read_at': null,
          'created_at': '2026-12-18T18:00:00+00:00',
        },
        <String, dynamic>{
          'id': 'n2',
          'event_type': 'appointment.doctor_apology',
          'payload': <String, dynamic>{
            'message': 'اعتذر الطبيب عن باقي اليوم من الساعة ٥ مساءً.',
            'appointment_id': 'appt1',
          },
          'read_at': null,
          'created_at': '2026-12-18T16:00:00+00:00',
        },
      ];
      final second = <Map<String, dynamic>>[
        <String, dynamic>{
          'id': 'n4',
          'event_type': 'appointment.rescheduled',
          'payload': <String, dynamic>{
            'appointment_id': 'appt1',
            'booking_reference': 'BK-1001',
            'starts_at': '2027-03-12T08:00:00Z',
            'status': 'rescheduled',
          },
          'read_at': null,
          'created_at': '2026-12-17T10:00:00+00:00',
        },
        <String, dynamic>{
          'id': 'n3',
          'event_type': 'appointment.confirmed',
          'payload': <String, dynamic>{
            'message': 'تم تأكيد حجزك في عيادة سمايل',
          },
          'read_at': '2026-12-17T09:00:00+00:00',
          'created_at': '2026-12-17T08:00:00+00:00',
        },
      ];
      return _json(<String, dynamic>{
        'data': page == 1 ? first : second,
        'meta': <String, dynamic>{
          'total': 3,
          'current_page': page,
          'last_page': 2,
          'unread_count': 2,
        },
      });
    }
    if (path == '/me/device-tokens' && request.method == 'POST') {
      final body = jsonDecode(request.body) as Map<String, dynamic>;
      final token = '${body['token'] ?? ''}';
      if (token.isEmpty) {
        return _json(<String, dynamic>{
          'message': 'The token field is required.',
        }, 422);
      }
      deviceTokens.add(token);
      return _json(<String, dynamic>{'registered': true}, 201);
    }
    if (path == '/me/device-tokens' && request.method == 'DELETE') {
      final body = request.body.isEmpty
          ? const <String, dynamic>{}
          : jsonDecode(request.body) as Map<String, dynamic>;
      forgottenDeviceTokens.add('${body['token'] ?? ''}');
      return _json(<String, dynamic>{'registered': false});
    }
    if (path == '/me/notifications/read-all' && request.method == 'POST') {
      return _json(<String, dynamic>{'marked': true});
    }
    if (path.startsWith('/me/notifications/') &&
        path.endsWith('/read') &&
        request.method == 'POST') {
      return _json(<String, dynamic>{'read': true});
    }

    return _json(<String, dynamic>{'message': 'Not found'}, 404);
  }

  http.Response _json(Map<String, dynamic> body, [int status = 200]) {
    return http.Response(
      jsonEncode(body),
      status,
      headers: <String, String>{'content-type': 'application/json'},
    );
  }
}
