import 'package:clinicflow/features/medical_file/ui/attachment_viewer.dart';
import 'package:clinicflow/features/medical_file/ui/patient_file_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// The patient's file shows the visits the API answers, not only the ones a
/// doctor wrote up.
///
/// Every visit in إتقان today has no clinical note, so a list built from "does
/// this visit have a note" is empty for every patient - and the prescription the
/// visit produced disappears with it. The file reads `GET /me/medical-file`,
/// which answers the visits themselves.
Future<void> settle(WidgetTester tester, {int steps = 12}) async {
  for (var i = 0; i < steps; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

Map<String, dynamic> visit({
  required String id,
  required String startsAt,
  String status = 'completed',
  String? doctor = 'د. محمود جميل',
  List<Map<String, dynamic>> records = const <Map<String, dynamic>>[],
  List<Map<String, dynamic>> prescriptions = const <Map<String, dynamic>>[],
}) => <String, dynamic>{
  'appointment_id': id,
  'starts_at': startsAt,
  'status': status,
  'doctor_name': doctor,
  'records': records,
  'prescriptions': prescriptions,
};

void main() {
  setUpAll(() async {
    await initializeDateFormatting();
  });

  testWidgets('a visit with no note still appears, with its prescription', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 2000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final FakeBackend backend = FakeBackend()
      ..medicalVisits = <Map<String, dynamic>>[
        visit(
          id: 'a1',
          startsAt: '2026-12-29T10:00:00+02:00',
          prescriptions: <Map<String, dynamic>>[
            <String, dynamic>{
              'id': 'rx1',
              'appointment_id': 'a1',
              'instructions': 'يحتاج رعاية ومتابعة',
              'lines': <Map<String, dynamic>>[
                <String, dynamic>{
                  'drug_name': 'Cefrofloxacin 500 tab',
                  'dose': '1',
                  'frequency': '3',
                  'duration': '15',
                },
              ],
            },
          ],
        ),
      ];

    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await settle(tester);

    // The visit is on the list even though nobody wrote a note on it.
    expect(find.text('د. محمود جميل'), findsOneWidget);
    // The row is a line, and the visit opens on a page of its own.
    expect(find.text('لم تُكتب ملاحظة لهذه الزيارة.'), findsNothing);
    // The health facts are on the health file's own page, not repeated here.
    expect(find.text('O+'), findsNothing);

    await tester.tap(find.text('د. محمود جميل'));
    await settle(tester);

    expect(find.text('تفاصيل الزيارة'), findsOneWidget);
    expect(find.text('لم تُكتب ملاحظة لهذه الزيارة.'), findsOneWidget);
    expect(find.text('الروشتة'), findsOneWidget);
    expect(find.textContaining('Cefrofloxacin 500 tab'), findsOneWidget);
    expect(find.text('يحتاج رعاية ومتابعة'), findsOneWidget);
  });

  testWidgets('the screen is called the medical record', (tester) async {
    tester.view.physicalSize = const Size(390, 2000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final FakeBackend backend = FakeBackend()
      ..medicalVisits = <Map<String, dynamic>>[
        visit(id: 'a3', startsAt: '2026-12-29T10:00:00+02:00'),
      ];

    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await settle(tester);

    // «السجل الطبي»: what it holds, not whose file it is (owner, 2026-12-30).
    expect(find.text('السجل الطبي'), findsOneWidget);
    expect(find.text('ملفي الطبي'), findsNothing);
    // No pencil: the one that was here opened the health file, not this record.
    expect(find.byIcon(Icons.edit_outlined), findsNothing);
  });

  testWidgets('a visit that does have a note shows it', (tester) async {
    tester.view.physicalSize = const Size(390, 2000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final FakeBackend backend = FakeBackend()
      ..medicalVisits = <Map<String, dynamic>>[
        visit(
          id: 'a2',
          startsAt: '2026-12-28T11:00:00+02:00',
          records: <Map<String, dynamic>>[
            <String, dynamic>{
              'id': 'r1',
              'diagnosis': 'تسوس ضرس',
              'notes': 'حشو ومراجعة بعد أسبوع',
              'attachments': <Map<String, dynamic>>[
                <String, dynamic>{
                  'id': 'f1',
                  'filename': 'xray.jpg',
                  'mime_type': 'image/jpeg',
                  'byte_size': 1200,
                  'kind': 'imaging',
                  'download_url': 'https://files.test/f1.jpg',
                },
              ],
            },
          ],
        ),
      ];

    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await settle(tester);

    await tester.tap(find.text('د. محمود جميل'));
    await settle(tester);

    expect(find.text('تسوس ضرس'), findsOneWidget);
    expect(find.text('حشو ومراجعة بعد أسبوع'), findsOneWidget);
    expect(find.textContaining('xray.jpg'), findsOneWidget);
    expect(find.text('لم تُكتب ملاحظة لهذه الزيارة.'), findsNothing);
  });

  testWidgets('a file with no visits and no facts still says so', (tester) async {
    tester.view.physicalSize = const Size(390, 1200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final FakeBackend backend = FakeBackend()..medicalProfile = null;
    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await settle(tester);

    expect(find.text('لا يوجد شيء مسجَّل بعد'), findsOneWidget);
  });

  testWidgets('tapping a visit opens it: prescription table and instructions', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 2000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final FakeBackend backend = FakeBackend()
      ..medicalVisits = <Map<String, dynamic>>[
        visit(
          id: 'a1',
          startsAt: '2026-12-29T10:00:00+02:00',
          prescriptions: <Map<String, dynamic>>[
            <String, dynamic>{
              'id': 'rx1',
              'appointment_id': 'a1',
              'instructions': 'يحتاج رعاية ومتابعة',
              'lines': <Map<String, dynamic>>[
                <String, dynamic>{
                  'drug_name': 'Cefrofloxacin 500 tab',
                  'dose': '1',
                  'frequency': '3',
                  'duration': '15',
                  'instructions': 'بعد الأكل',
                },
              ],
            },
          ],
        ),
      ];

    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await settle(tester);

    // The list is a list: a row carries who and when, and nothing is expanded in
    // place (owner, 2026-12-30).
    expect(find.text('د. محمود جميل'), findsOneWidget);
    expect(find.text('لم تُكتب ملاحظة لهذه الزيارة.'), findsNothing);
    expect(find.textContaining('Cefrofloxacin 500 tab'), findsNothing);

    // Tapping the row opens the visit on its own page, with the prescription the
    // visit produced: the drug, then its numbers, then the sentence the doctor added.
    await tester.tap(find.text('د. محمود جميل'));
    await settle(tester);

    expect(find.text('تفاصيل الزيارة'), findsOneWidget);
    // The page lays the script out as a table: the drug, then its numbers as cells.
    expect(find.textContaining('Cefrofloxacin 500 tab'), findsOneWidget);
    expect(find.text('يحتاج رعاية ومتابعة'), findsOneWidget);

    // And the page carries a back control, which returns to the list.
    expect(find.byType(BackButton), findsOneWidget);
    await tester.tap(find.byType(BackButton));
    await settle(tester);
    expect(find.text('السجل الطبي'), findsOneWidget);
    expect(find.text('تفاصيل الزيارة'), findsNothing);
  });

  testWidgets('tapping a visit with a note and a file shows both', (tester) async {
    tester.view.physicalSize = const Size(390, 2000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final FakeBackend backend = FakeBackend()
      ..medicalVisits = <Map<String, dynamic>>[
        visit(
          id: 'a2',
          startsAt: '2026-12-28T11:00:00+02:00',
          records: <Map<String, dynamic>>[
            <String, dynamic>{
              'id': 'r1',
              'diagnosis': 'تسوس ضرس',
              'notes': 'حشو ومراجعة بعد أسبوع',
              'attachments': <Map<String, dynamic>>[
                <String, dynamic>{
                  'id': 'f1',
                  'filename': 'xray.jpg',
                  'mime_type': 'image/jpeg',
                  'byte_size': 1200,
                  'kind': 'imaging',
                  'download_url': 'https://files.test/f1.jpg',
                },
              ],
            },
          ],
        ),
      ];

    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await settle(tester);

    // The row is a line: nothing of the note is on the list.
    expect(find.text('تسوس ضرس'), findsNothing);

    await tester.tap(find.text('د. محمود جميل'));
    await settle(tester);

    // On the visit's page the note and its file are both there.
    expect(find.text('تسوس ضرس'), findsOneWidget);
    expect(find.text('حشو ومراجعة بعد أسبوع'), findsOneWidget);
    expect(find.text('xray.jpg'), findsOneWidget);
    expect(find.text('أشعة'), findsOneWidget);
    expect(find.text('لم تُكتب ملاحظة لهذه الزيارة.'), findsNothing);

    // The file is a control, not a line: the page it opens is the viewer the
    // file had before the visit moved onto a page of its own.
    expect(find.byType(AttachmentTile), findsOneWidget);
    await tester.tap(find.byType(AttachmentTile));
    await settle(tester);

    expect(find.byType(AttachmentViewerPage), findsOneWidget);
    // A picture opens with zoom and pan, and the download beside it.
    expect(find.byType(InteractiveViewer), findsOneWidget);
    expect(
      find.descendant(
        of: find.byType(AttachmentViewerPage),
        matching: find.byIcon(Icons.download_outlined),
      ),
      findsOneWidget,
    );
  });

  testWidgets('a PDF on the visit page is a control too', (tester) async {
    tester.view.physicalSize = const Size(390, 2000);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    final FakeBackend backend = FakeBackend()
      ..medicalVisits = <Map<String, dynamic>>[
        visit(
          id: 'a3',
          startsAt: '2026-12-27T10:00:00+02:00',
          records: <Map<String, dynamic>>[
            <String, dynamic>{
              'id': 'r3',
              'diagnosis': 'التهاب',
              'notes': 'راحة ومضاد',
              'attachments': <Map<String, dynamic>>[
                <String, dynamic>{
                  'id': 'f3',
                  'filename': 'lab.pdf',
                  'mime_type': 'application/pdf',
                  'byte_size': 4200,
                  'kind': 'lab',
                  'download_url': 'https://files.test/f3.pdf',
                },
              ],
            },
          ],
        ),
      ];

    final Harness harness = Harness(backend: backend);
    await harness.signIn();
    await tester.pumpWidget(harness.screen(const PatientFilePage()));
    await settle(tester);

    await tester.tap(find.text('د. محمود جميل'));
    await settle(tester);

    expect(find.text('lab.pdf'), findsOneWidget);
    expect(find.text('تحاليل'), findsOneWidget);
    expect(
      tester.widget<InkWell>(
        find.ancestor(of: find.text('lab.pdf'), matching: find.byType(InkWell)),
      ).onTap,
      isNotNull,
    );
  });
}
