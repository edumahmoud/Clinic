import 'package:clinicflow/core/branding.dart';
import 'package:clinicflow/features/auth/ui/brand_mark.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// The centre's mark on a coloured surface.
///
/// The platform keeps two copies of a logo: the picture as uploaded, and one with
/// its background taken out. A coloured band draws the second one - the first is a
/// white square there - and a centre that has no second copy keeps the first.
void main() {
  tearDown(() => Branding.current = const Branding());

  Future<String?> drawnUrl(WidgetTester tester, {required bool onColour}) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Directionality(
          textDirection: TextDirection.rtl,
          child: Center(
            child: BrandMark(size: 64, bare: true, onColour: onColour),
          ),
        ),
      ),
    );

    final Image image = tester.widget<Image>(find.byType(Image));

    return (image.image as NetworkImage).url;
  }

  testWidgets('a coloured surface draws the cut-out, not the picture on white', (tester) async {
    Branding.current = const Branding(
      providerId: 'p-1',
      name: 'مركز إتقان',
      logoUrl: '/api/v1/providers/p-1/logo?v=aaa',
      logoTransparentUrl: '/api/v1/providers/p-1/logo?variant=transparent&v=bbb',
    );

    expect(await drawnUrl(tester, onColour: true), contains('variant=transparent'));
  });

  testWidgets('a pale surface draws the logo as it was uploaded', (tester) async {
    Branding.current = const Branding(
      providerId: 'p-1',
      name: 'مركز إتقان',
      logoUrl: '/api/v1/providers/p-1/logo?v=aaa',
      logoTransparentUrl: '/api/v1/providers/p-1/logo?variant=transparent&v=bbb',
    );

    expect(await drawnUrl(tester, onColour: false), contains('v=aaa'));
    expect(await drawnUrl(tester, onColour: false), isNot(contains('variant=transparent')));
  });

  testWidgets('a centre with no cut-out keeps the logo it uploaded', (tester) async {
    Branding.current = const Branding(
      providerId: 'p-1',
      name: 'مركز إتقان',
      logoUrl: '/api/v1/providers/p-1/logo?v=aaa',
    );

    expect(await drawnUrl(tester, onColour: true), contains('v=aaa'));
  });
}
