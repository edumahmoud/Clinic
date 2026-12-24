import 'dart:typed_data';

import 'package:clinicflow/core/media.dart';
import 'package:clinicflow/core/photo_picker.dart';
import 'package:clinicflow/core/widgets/initials_avatar.dart';
import 'package:clinicflow/features/profile/ui/account_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// A picker that answers with a small picture instead of opening the phone's.
class _FakePicker extends PhotoPicker {
  const _FakePicker();

  @override
  Future<PickedPhoto?> pick(PhotoSource source) async => PickedPhoto(
        bytes: Uint8List.fromList(List<int>.filled(64, 7)),
        filename: 'me.jpg',
      );
}

void main() {
  // The one thing that made a saved picture invisible: the API answers with a
  // path, the avatar handed that path straight to Image.network, and a widget
  // given an address with no host draws nothing at all. Every other picture in
  // the app went through mediaUrl; this face did not.
  testWidgets('a photo the API names as a path is asked for as a whole address', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: PhotoAvatar(
            initials: 'MR',
            photoUrl: 'patients/p1/photo?v=abc&token=t',
          ),
        ),
      ),
    );
    await tester.pump();

    final Image image = tester.widget<Image>(find.byType(Image));
    final NetworkImage provider = image.image as NetworkImage;
    final String expected = mediaUrl('patients/p1/photo?v=abc&token=t')!;

    expect(expected, startsWith('http'));
    expect(provider.url, expected);
  });

  // A dead address must leave the letters, not a hole: the old builder answered
  // with an empty box, so a picture that never loaded looked like a screen that
  // had simply not drawn a face.
  testWidgets('a picture that will not load falls back to the initials', (
    tester,
  ) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: PhotoAvatar(
            initials: 'MR',
            photoUrl: 'https://clinic.test/patients/p1/photo?v=abc',
          ),
        ),
      ),
    );
    await tester.pump();

    final Image image = tester.widget<Image>(find.byType(Image));
    final BuildContext context = tester.element(find.byType(PhotoAvatar));
    final Widget fallback = image.errorBuilder!(
      context,
      Exception('gone'),
      StackTrace.empty,
    );

    expect(fallback, isA<InitialsAvatar>());
  });

  testWidgets('the account photo goes up, then comes back down', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    final PhotoPicker original = PhotoPicker.instance;
    PhotoPicker.instance = const _FakePicker();
    addTearDown(() => PhotoPicker.instance = original);

    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    // No photo yet: the circle carries the letters.
    expect(find.byType(InitialsAvatar), findsWidgets);

    await tester.tap(find.byType(PhotoAvatar).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('اختيار من المعرض'));
    await tester.pumpAndSettle();

    expect(backend.photoUploads, 1, reason: 'the picture reached the API');

    // And the way back: the photo is cleared and the letters return.
    await tester.tap(find.byType(PhotoAvatar).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('إزالة الصورة'));
    await tester.pumpAndSettle();

    expect(backend.profilePatient()['photo_url'], isNull);
    expect(find.byType(InitialsAvatar), findsWidgets);
  });

  testWidgets('the new picture shows the moment the upload answers', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    final PhotoPicker original = PhotoPicker.instance;
    PhotoPicker.instance = const _FakePicker();
    addTearDown(() => PhotoPicker.instance = original);

    // The upload answers with the address; the profile read back does not have
    // it yet, which is the state that used to leave the circle on the letters.
    backend.photoInProfile = false;

    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    await tester.tap(find.byType(PhotoAvatar).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('اختيار من المعرض'));
    await tester.pumpAndSettle();

    expect(backend.photoUploads, 1);
    final List<String> shown = tester
        .widgetList<Image>(find.byType(Image))
        .map((Image image) => image.image)
        .whereType<NetworkImage>()
        .map((NetworkImage provider) => provider.url)
        .toList();
    expect(
      shown,
      contains(backend.uploadedPhotoUrl),
      reason: 'the circle draws the address the upload answered with',
    );
  });

  testWidgets('a photo over two megabytes never reaches the API', (
    tester,
  ) async {
    final backend = FakeBackend();
    final harness = Harness(backend: backend);
    await harness.signIn();

    final PhotoPicker original = PhotoPicker.instance;
    PhotoPicker.instance = const _HugePicker();
    addTearDown(() => PhotoPicker.instance = original);

    await tester.pumpWidget(harness.screen(const AccountPage()));
    await tester.pumpAndSettle();

    await tester.tap(find.byType(PhotoAvatar).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('التقاط صورة'));
    await tester.pumpAndSettle();

    expect(backend.photoUploads, 0);
    expect(find.text('الصورة أكبر من ٢ ميجابايت. اختر صورة أصغر.'), findsOneWidget);
  });
}

class _HugePicker extends PhotoPicker {
  const _HugePicker();

  @override
  Future<PickedPhoto?> pick(PhotoSource source) async => PickedPhoto(
        bytes: Uint8List(3 * 1024 * 1024),
        filename: 'huge.jpg',
      );
}
