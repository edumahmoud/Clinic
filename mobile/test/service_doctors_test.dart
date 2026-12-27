import 'package:clinicflow/features/departments/ui/departments_page.dart';
import 'package:clinicflow/features/doctors/ui/doctors_page.dart';
import 'package:clinicflow/features/marketplace/data/provider_specialty.dart';
import 'package:clinicflow/features/marketplace/models/marketplace.dart';
import 'package:flutter_test/flutter_test.dart';

/// A service opens the doctors the centre assigned it to.
///
/// The home's service disc used to open the whole doctors list, so a patient who
/// tapped «كشف» met every doctor in the centre. The catalogue names the service on
/// every offering, so the answer was already on the screen: these tests hold the
/// filter to it, including the service nobody is assigned to.
void main() {
  Offering offer(
    String service,
    String doctor, {
    String? id,
    String? specialty,
  }) => Offering(
    id: id ?? '$service-$doctor',
    serviceId: service,
    doctorProfileId: doctor,
    bookingMode: 'slot',
    durationMinutes: 30,
    priceMinor: 30000,
    currency: 'EGP',
    collectionPolicy: 'at_visit',
    doctorName: doctor,
    doctorSpecialty: specialty,
  );

  ClinicCatalogue catalogue(List<Offering> offerings) => ClinicCatalogue(
    providerId: 'p-1',
    services: const <ProviderService>[
      ProviderService(
        id: 'svc-checkup',
        nameAr: 'كشف',
        nameEn: 'Check-up',
        defaultDurationMinutes: 30,
      ),
      ProviderService(
        id: 'svc-implant',
        nameAr: 'زراعة',
        nameEn: 'Implant',
        defaultDurationMinutes: 60,
      ),
      ProviderService(
        id: 'svc-clean',
        nameAr: 'تنظيف',
        nameEn: 'Cleaning',
        defaultDurationMinutes: 30,
      ),
    ],
    offerings: offerings,
  );

  test('a service one doctor gives answers with that one doctor', () {
    final doctors = doctorsForService(
      catalogue(<Offering>[
        offer('svc-implant', 'doc-haitam'),
        offer('svc-checkup', 'doc-gamiel'),
        offer('svc-checkup', 'doc-karim'),
      ]),
      'ar',
      'svc-implant',
    );

    expect(doctors.map((CenterDoctor doctor) => doctor.id), <String>['doc-haitam']);
  });

  test('a service three doctors give answers with the three of them', () {
    final doctors = doctorsForService(
      catalogue(<Offering>[
        offer('svc-checkup', 'doc-gamiel'),
        offer('svc-checkup', 'doc-karim'),
        offer('svc-checkup', 'doc-sara'),
        offer('svc-implant', 'doc-haitam'),
      ]),
      'ar',
      'svc-checkup',
    );

    expect(
      doctors.map((CenterDoctor doctor) => doctor.id).toSet(),
      <String>{'doc-gamiel', 'doc-karim', 'doc-sara'},
    );
  });

  test('a service nobody is assigned to answers with nobody, never with everyone', () {
    final doctors = doctorsForService(
      catalogue(<Offering>[
        offer('svc-checkup', 'doc-gamiel'),
        offer('svc-checkup', 'doc-karim'),
        offer('svc-implant', 'doc-haitam'),
      ]),
      'ar',
      'svc-clean',
    );

    expect(doctors, isEmpty);
  });

  test('a doctor who gives two services is counted once for the one asked about', () {
    final doctors = doctorsForService(
      catalogue(<Offering>[
        offer('svc-checkup', 'doc-gamiel', id: 'o-1'),
        offer('svc-checkup', 'doc-gamiel', id: 'o-2'),
        offer('svc-implant', 'doc-gamiel', id: 'o-3'),
      ]),
      'ar',
      'svc-checkup',
    );

    expect(doctors.length, 1);
    expect(doctors.single.id, 'doc-gamiel');
  });

  test('a specialty counts the doctors its tap opens, not the doctors it names', () {
    // Two doctors carry the specialty «علاج الجذور»; one of them has a live
    // offering, the other's was retired and is not in the catalogue at all.
    final catalogueWithOne = catalogue(<Offering>[
      offer('svc-checkup', 'doc-karim', specialty: 'علاج الجذور'),
    ]);

    final counted = specialtiesWithLiveCounts(
      const <ProviderSpecialty>[
        ProviderSpecialty(id: 'sp-1', name: 'علاج الجذور', doctorsCount: 2),
      ],
      catalogueWithOne,
      'ar',
    );

    expect(counted.single.doctorsCount, 1);
    expect(
      doctorsInCategory(catalogueWithOne, 'ar', 'علاج الجذور').length,
      1,
      reason: 'the number and the list are the same question',
    );
  });

  test('a specialty whose two doctors both have an offering counts two', () {
    final both = ClinicCatalogue(
      providerId: 'p-1',
      services: const <ProviderService>[
        ProviderService(
          id: 'svc-checkup',
          nameAr: 'كشف',
          nameEn: 'Check-up',
          defaultDurationMinutes: 30,
        ),
      ],
      offerings: <Offering>[
        offer('svc-checkup', 'doc-karim', specialty: 'علاج الجذور'),
        offer('svc-checkup', 'doc-tajriba', specialty: 'علاج الجذور'),
      ],
    );

    final counted = specialtiesWithLiveCounts(
      const <ProviderSpecialty>[
        ProviderSpecialty(id: 'sp-1', name: 'علاج الجذور', doctorsCount: 2),
      ],
      both,
      'ar',
    );

    expect(counted.single.doctorsCount, 2);
  });

  test('a service with no id answers with nobody rather than with everybody', () {
    final doctors = doctorsForService(
      catalogue(<Offering>[
        offer('svc-checkup', 'doc-gamiel'),
        offer('svc-implant', 'doc-haitam'),
      ]),
      'ar',
      '',
    );

    expect(doctors, isEmpty);
  });
}
