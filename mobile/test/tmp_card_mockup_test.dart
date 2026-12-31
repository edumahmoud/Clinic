import 'dart:io';

import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:clinicflow/core/theme/app_theme.dart';
import 'package:clinicflow/core/widgets/doctor_avatar.dart';
import 'package:clinicflow/features/auth/models/user.dart' show initialsOf;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

Future<void> _loadFonts() async {
  final FontLoader loader = FontLoader('IBMPlexSansArabic');
  for (final String path in <String>[
    'assets/fonts/IBMPlexSansArabic-Regular.ttf',
    'assets/fonts/IBMPlexSansArabic-Bold.ttf',
  ]) {
    loader.addFont(rootBundle.load(path));
  }
  await loader.load();
  final String? root = Platform.environment['FLUTTER_ROOT'];
  if (root != null) {
    final File file = File(
      '$root/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf',
    );
    if (file.existsSync()) {
      final FontLoader icons = FontLoader('MaterialIcons');
      icons.addFont(
        Future<ByteData>.value(ByteData.view(file.readAsBytesSync().buffer)),
      );
      await icons.load();
    }
  }
}

const List<String> _days = <String>['س', 'ح', 'ن', 'ث', 'ر', 'خ', 'ج'];

void main() {
  setUpAll(_loadFonts);

  testWidgets('mockup: two doctor cards', (tester) async {
    final Harness harness = Harness(backend: FakeBackend());
    await harness.signIn();
    await harness.locale.setLocale(const Locale('ar'));
    tester.view.physicalSize = const Size(820, 720);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      harness.screen(
        Scaffold(
          backgroundColor: const Color(0xFFF6F4F1),
          body: SafeArea(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Expanded(child: _Labelled(letter: 'أ', note: 'كارت الموك أب المضغوط', child: const _CompactCard())),
                  const SizedBox(width: 16),
                  Expanded(child: _Labelled(letter: 'ب', note: 'التايل الحالي، أصغر، ومعه الثلاثة', child: const _TileCard())),
                ],
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/tmp_card_mockup.png'),
    );
  });
}

class _Labelled extends StatelessWidget {
  const _Labelled({required this.letter, required this.note, required this.child});
  final String letter;
  final String note;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Row(
          children: <Widget>[
            Container(
              width: 22,
              height: 22,
              alignment: Alignment.center,
              decoration: const BoxDecoration(color: AppColors.text, shape: BoxShape.circle),
              child: Text(letter, style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700)),
            ),
            const SizedBox(width: 8),
            Expanded(child: Text(note, style: const TextStyle(fontSize: 12, color: AppColors.mutedStrong))),
          ],
        ),
        const SizedBox(height: 10),
        child,
      ],
    );
  }
}

/// The week strip: seven letters, the days with free hours filled.
class _Strip extends StatelessWidget {
  const _Strip({required this.free});
  final List<int> free;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: <Widget>[
        for (int i = 0; i < _days.length; i++)
          Column(
            children: <Widget>[
              Text(_days[i], style: const TextStyle(fontSize: 9, color: AppColors.muted)),
              const SizedBox(height: 3),
              Container(
                width: 8,
                height: 8,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: free.contains(i) ? AppColors.primary : Colors.transparent,
                  border: Border.all(
                    color: free.contains(i) ? AppColors.primary : AppColors.border,
                  ),
                ),
              ),
            ],
          ),
      ],
    );
  }
}

class _WeekButton extends StatelessWidget {
  const _WeekButton({this.full = false});
  final bool full;

  @override
  Widget build(BuildContext context) {
    final Widget label = Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: <Widget>[
        Icon(Icons.calendar_month_outlined, size: 14, color: AppColors.primary),
        const SizedBox(width: 6),
        Text('أسبوعه', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.primary)),
      ],
    );
    return Container(
      width: full ? double.infinity : null,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadius.pill),
        border: Border.all(color: AppColors.primary),
      ),
      child: label,
    );
  }
}

class _NextLine extends StatelessWidget {
  const _NextLine({this.centred = false});
  final bool centred;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: centred ? CrossAxisAlignment.center : CrossAxisAlignment.start,
      children: const <Widget>[
        Text('أقرب موعد متاح', style: TextStyle(fontSize: 10.5, color: AppColors.muted)),
        SizedBox(height: 2),
        Text('الخميس ٢ يناير، ١١:٠٠ ص', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: AppColors.text)),
      ],
    );
  }
}

/// A: the mockup's compact card.
class _CompactCard extends StatelessWidget {
  const _CompactCard();

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.background,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              const DoctorAvatar(name: 'سارة سعيد', size: 42),
              const SizedBox(width: 10),
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: const <Widget>[
                  Text('سارة سعيد', style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700, color: AppColors.text)),
                  SizedBox(height: 2),
                  Text('أسنان الأطفال', style: TextStyle(fontSize: 11.5, color: AppColors.muted)),
                ],
              ),
            ],
          ),
          const SizedBox(height: 10),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
            decoration: BoxDecoration(
              color: AppColors.surfaceAlt,
              borderRadius: BorderRadius.circular(AppRadius.pill),
            ),
            child: const Text('مركز طامية', style: TextStyle(fontSize: 11, color: AppColors.mutedStrong)),
          ),
          const SizedBox(height: 10),
          const _NextLine(),
          const SizedBox(height: 10),
          Row(
            children: <Widget>[
              const _WeekButton(),
              const SizedBox(width: 10),
              const Expanded(child: _Strip(free: <int>[5, 6, 0, 1, 2])),
            ],
          ),
        ],
      ),
    );
  }
}

/// B: today's tile, smaller, with the three additions under it.
class _TileCard extends StatelessWidget {
  const _TileCard();

  @override
  Widget build(BuildContext context) {
    final Color tint = DoctorAvatar.tintFor('b9bd7436');
    return Container(
      decoration: BoxDecoration(
        color: tint.withValues(alpha: 0.16),
        borderRadius: BorderRadius.circular(AppRadius.tile),
        border: Border.all(color: tint.withValues(alpha: 0.45)),
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: <Widget>[
          SizedBox(
            height: 96,
            width: double.infinity,
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: AlignmentDirectional.topStart,
                  end: AlignmentDirectional.bottomEnd,
                  colors: <Color>[tint, tint.withValues(alpha: 0.62)],
                ),
              ),
              child: Center(
                child: Text(
                  initialsOf('سارة سعيد'),
                  style: const TextStyle(fontSize: 30, fontWeight: FontWeight.w700, color: Colors.white),
                ),
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
            child: Column(
              children: <Widget>[
                const Text('سارة سعيد', style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700, color: AppColors.text)),
                const SizedBox(height: 2),
                const Text('أسنان الأطفال', style: TextStyle(fontSize: 11.5, color: AppColors.muted)),
                const SizedBox(height: 8),
                const Divider(height: 1, color: AppColors.border),
                const SizedBox(height: 8),
                const _NextLine(centred: true),
                const SizedBox(height: 8),
                const _Strip(free: <int>[5, 6, 0, 1, 2]),
                const SizedBox(height: 10),
                const _WeekButton(full: true),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
