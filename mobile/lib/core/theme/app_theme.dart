import 'package:flutter/material.dart';

/// The ClinicFlow palette, taken from the mobile design file: one clinical green,
/// white surfaces, grey hairlines, and red only where something is wrong.
/// One elevation for the whole app.
///
/// The page behind a card is white, so a white shadow is invisible on it: what reads as
/// lift is a low-opacity ink shadow, wide and soft, sitting just under the card. These are
/// the values the doctor card on the home has always used; the rest of the screen now uses
/// the same ones, so there is one idea of how high a card sits instead of one shadowed
/// block among flat ones.
class AppElevation {
  static const List<BoxShadow> card = <BoxShadow>[
    BoxShadow(
      color: Color(0x141F2A33),
      blurRadius: 14,
      spreadRadius: -2,
      offset: Offset(0, 6),
    ),
  ];
}

class AppColors {
  const AppColors._();

  // The centre's own palette: a warm coral for what you press, teal and lime
  // for what you read. The palette's coral is 3.3:1 against white, under AA, so
  // the button colour is its darker step at 4.9:1; the palette's own coral
  // stays for accents.
  // The centre's coral carries the app again: primary actions, the active
  // state, the brand. The teal stays as the accent it was before, used in a few
  // places only.
  static const Color _defaultPrimary = Color(0xFFC9452F);
  static const Color _defaultPrimaryDark = Color(0xFFA83824);
  static const Color _defaultPrimarySoft = Color(0xFFE6F6F3);

  /// The accent in use. It starts as the app's own coral and moves onto the
  /// centre's colour when the platform names one at launch.
  static Color primary = _defaultPrimary;
  static Color primaryDark = _defaultPrimaryDark;
  static Color primarySoft = _defaultPrimarySoft;
  static const Color coral = Color(0xFFE25845);
  static const Color coralLight = Color(0xFFF18357);
  static const Color peach = Color(0xFFFAC372);
  static const Color teal = Color(0xFF88D5C9);

  /// The teal family's dark step: the accent's own ink, never a fill.
  static const Color tealDark = Color(0xFF1F7A6B);

  /// A free time's own tint: the palette's peach, lightened until the ink on
  /// it reads comfortably. It says «this one you can take» without shouting.
  static const Color peachSoft = Color(0xFFFEF0DC);
  static const Color lime = Color(0xFFADC865);
  static const Color background = Color(0xFFFFFFFF);
  static const Color surfaceAlt = Color(0xFFF7F9F9);
  static const Color border = Color(0xFFB9E4DD);
  static const Color text = Color(0xFF1F2A33);
  static const Color muted = Color(0xFF6B7280);

  /// A grey dark enough to read on a pale tile in daylight: a booked time is
  /// information a patient needs in the street, not a decoration.
  static const Color mutedStrong = Color(0xFF4B5563);
  static const Color subtle = Color(0xFF9CA3AF);
  static const Color danger = Color(0xFFB42318);
  static const Color dangerSoft = Color(0xFFFEF3F2);
  static const Color star = Color(0xFFF59E0B);

  /// Moves the palette onto the centre's own colour, as `GET /branding` sends
  /// it. The darker step and the soft tint are derived here so a centre that
  /// picks any colour still gets readable ink on its accent and a plate that
  /// reads as a tint of it, not a second colour from a list.
  /// What the app paints when the platform told it nothing about the centre: a
  /// neutral ink that is deliberately not the app's own coral and not any
  /// centre's colour. A failed `GET /branding` has to look like a failure - an
  /// app that quietly keeps a plausible colour hides the one problem the screen
  /// could show.
  static const Color unbrandedPrimary = Color(0xFF1F7A6B);
  static const Color unbrandedPrimaryDark = Color(0xFF155A4E);
  static const Color unbrandedPrimarySoft = Color(0xFFE4F1EE);

  /// The palette of an app that could not read who it is for.
  static void useUnbrandedPalette() {
    primary = unbrandedPrimary;
    primaryDark = unbrandedPrimaryDark;
    primarySoft = unbrandedPrimarySoft;
  }

  static void applyBrand(Color? colour) {
    if (colour == null) {
      primary = _defaultPrimary;
      primaryDark = _defaultPrimaryDark;
      primarySoft = _defaultPrimarySoft;
      return;
    }
    final HSLColor hsl = HSLColor.fromColor(colour);
    primary = colour;
    primaryDark = hsl
        .withLightness((hsl.lightness - 0.12).clamp(0.0, 1.0))
        .toColor();
    primarySoft = Color.alphaBlend(
      colour.withValues(alpha: 0.12),
      const Color(0xFFFFFFFF),
    );
  }

  /// A step of [colour] deep enough to carry white words on it.
  ///
  /// A centre picks any colour, including a pale one. A pale card of white text
  /// is unreadable, and the answer is the colour's own deep shade, never a
  /// different colour borrowed from somewhere else.
  static Color inkSafe(Color colour) {
    final HSLColor hsl = HSLColor.fromColor(colour);
    for (double lightness = hsl.lightness; lightness > 0.06; lightness -= 0.04) {
      final Color candidate = hsl.withLightness(lightness).toColor();
      if (candidate.computeLuminance() <= 0.18) {
        return candidate;
      }
    }
    return const Color(0xFF111827);
  }

  /// The ink that reads on [colour]: white on a deep fill, the app's own text
  /// ink on a pale one. A badge or a chip is small, so a pale colour belongs
  /// there as long as the word on it stays dark.
  static Color inkOn(Color colour) =>
      colour.computeLuminance() > 0.45 ? text : const Color(0xFFFFFFFF);

  /// A state that needs the patient's attention but is not a failure: the phone
  /// is not confirmed yet, so a booking waits. Peach, not red: nothing is
  /// broken, something is missing.
  static const Color caution = Color(0xFF8A5A00);
  static const Color cautionSoft = Color(0xFFFFF6E5);
  static const Color cautionBorder = Color(0xFFFAC372);

  // The secondary colour of the product: the light teal. It is what a chosen
  // thing wears — a chosen time, a chosen day — so the colour that says «you
  // pressed this» is never the colour of the button that finishes the job.
  //
  // It is a light fill, so what is written on it is the app's own ink, never
  // white: white on this teal is 1.7:1 and would be unreadable.
  //
  // A centre picks its own accent, and the secondary travels with it: one pair
  // per accent, so changing the accent changes both. Today the app is built in
  // the centre's coral; the pair table already holds the rows a picker needs.
  static const Color secondary = teal;
  static const Color onSecondary = text;
}

/// Spacing scale: everything in the app is a multiple of four.
class AppSpacing {
  const AppSpacing._();

  static const double xs = 4;
  static const double sm = 8;
  static const double md = 12;
  static const double lg = 16;
  static const double xl = 20;
  static const double xxl = 24;
  static const double xxxl = 32;
}

class AppRadius {
  const AppRadius._();

  static const double card = 12;

  /// The doctor cards: generous corners, so the face and the name sit in a
  /// soft tile rather than a list row.
  static const double tile = 22;
  static const double field = 10;
  static const double button = 10;
  static const double pill = 999;
}

/// IBM Plex Sans Arabic carries both scripts; the Latin family is the fallback so
/// English text keeps its own letterforms.
const String kFontFamily = 'IBMPlexSansArabic';
const List<String> kFontFallback = <String>['IBMPlexSans'];

ThemeData buildAppTheme() {
  final scheme = ColorScheme.light(
    primary: AppColors.primary,
    onPrimary: Colors.white,
    secondary: AppColors.primaryDark,
    onSecondary: Colors.white,
    surface: AppColors.background,
    onSurface: AppColors.text,
    error: AppColors.danger,
    onError: Colors.white,
    outline: AppColors.border,
  );

  final base = ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: AppColors.background,
    fontFamily: kFontFamily,
    fontFamilyFallback: kFontFallback,
    splashFactory: InkSparkle.splashFactory,
  );

  final textTheme = base.textTheme
      .copyWith(
        headlineSmall: const TextStyle(
          fontSize: 24,
          fontWeight: FontWeight.w600,
          height: 1.3,
          letterSpacing: -0.2,
        ),
        titleLarge: const TextStyle(
          fontSize: 20,
          fontWeight: FontWeight.w600,
          height: 1.35,
        ),
        titleMedium: const TextStyle(
          fontSize: 16,
          fontWeight: FontWeight.w600,
          height: 1.4,
        ),
        bodyLarge: const TextStyle(fontSize: 15, height: 1.5),
        bodyMedium: const TextStyle(fontSize: 14, height: 1.5),
        bodySmall: const TextStyle(
          fontSize: 12,
          height: 1.45,
          color: AppColors.muted,
        ),
        labelLarge: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
      )
      .apply(
        bodyColor: AppColors.text,
        displayColor: AppColors.text,
        fontFamily: kFontFamily,
        fontFamilyFallback: kFontFallback,
      );

  return base.copyWith(
    textTheme: textTheme,
    appBarTheme: const AppBarTheme(
      backgroundColor: AppColors.background,
      surfaceTintColor: Colors.transparent,
      foregroundColor: AppColors.text,
      elevation: 0,
      centerTitle: false,
      titleTextStyle: TextStyle(
        fontFamily: kFontFamily,
        fontFamilyFallback: kFontFallback,
        fontSize: 18,
        fontWeight: FontWeight.w600,
        color: AppColors.text,
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: AppColors.background,
      contentPadding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.lg,
        vertical: AppSpacing.lg,
      ),
      hintStyle: const TextStyle(color: AppColors.subtle, fontSize: 14),
      labelStyle: const TextStyle(color: AppColors.muted, fontSize: 13),
      border: _fieldBorder(AppColors.border),
      enabledBorder: _fieldBorder(AppColors.border),
      focusedBorder: _fieldBorder(AppColors.primary, width: 1.6),
      errorBorder: _fieldBorder(AppColors.danger),
      focusedErrorBorder: _fieldBorder(AppColors.danger, width: 1.6),
    ),
    dividerTheme: const DividerThemeData(
      color: AppColors.border,
      thickness: 1,
      space: 1,
    ),
    snackBarTheme: const SnackBarThemeData(
      backgroundColor: AppColors.text,
      contentTextStyle: TextStyle(
        fontFamily: kFontFamily,
        fontFamilyFallback: kFontFallback,
        color: Colors.white,
        fontSize: 14,
      ),
      behavior: SnackBarBehavior.floating,
    ),
    filledButtonTheme: FilledButtonThemeData(
      // The palette's coral, carried by the dark ink: white on this coral is
      // 2.6:1, and a button nobody can read is not a button.
      style: FilledButton.styleFrom(
        backgroundColor: AppColors.primary,
        foregroundColor: Colors.white,
        minimumSize: const Size.fromHeight(52),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.button),
        ),
        textStyle: const TextStyle(
          fontFamily: kFontFamily,
          fontFamilyFallback: kFontFallback,
          fontSize: 16,
          fontWeight: FontWeight.w700,
        ),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: AppColors.primary,
        minimumSize: const Size.fromHeight(52),
        side: const BorderSide(color: AppColors.border),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppRadius.button),
        ),
        textStyle: const TextStyle(
          fontFamily: kFontFamily,
          fontFamilyFallback: kFontFallback,
          fontSize: 15,
          fontWeight: FontWeight.w600,
        ),
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        foregroundColor: AppColors.primary,
        textStyle: const TextStyle(
          fontFamily: kFontFamily,
          fontFamilyFallback: kFontFallback,
          fontSize: 14,
          fontWeight: FontWeight.w600,
        ),
      ),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: AppColors.background,
      surfaceTintColor: Colors.transparent,
      indicatorColor: AppColors.primarySoft,
      height: 64,
      labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
    ),
  );
}

OutlineInputBorder _fieldBorder(Color color, {double width = 1}) {
  return OutlineInputBorder(
    borderRadius: BorderRadius.circular(AppRadius.field),
    borderSide: BorderSide(color: color, width: width),
  );
}
