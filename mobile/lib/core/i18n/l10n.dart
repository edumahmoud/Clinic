import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../format.dart';

import 'package:shared_preferences/shared_preferences.dart';

import 'strings.dart';

/// Three written sets: فصحى, العامية المصرية and English, all spelled out in
/// `strings.dart`.
///
/// A patient reads one of them; the choice is theirs and it is remembered. The
/// two Arabic sets share a script, a direction and a set of digits, so they
/// differ only in wording: فصحى is the standard register the platform writes
/// in, and العامية is there because a patient may prefer to read the app in the
/// words they speak. A test fails if one set is missing a key another has, so
/// nothing ever falls back to a raw key.
class L10n {
  const L10n(this.locale);

  final Locale locale;

  bool get isArabic => locale.languageCode == 'ar';

  static L10n of(BuildContext context) {
    final String? chosen = L10nScope.tagOf(context);
    if (chosen != null) {
      return L10n(LocaleController.localeFor(chosen));
    }
    return Localizations.of<L10n>(context, L10n) ?? const L10n(Locale('ar'));
  }

  // فصحى and English. The colloquial set is still in the repository, but nothing reaches
  // it: the picker does not offer it and a saved choice of it reads as فصحى, so a patient
  // who once chose عامية is not dropped into English by the change.
  static const List<Locale> supportedLocales = <Locale>[
    Locale('ar'),
    Locale('en'),
  ];

  /// Which written set a locale reads. The two Arabic registers are told apart
  /// by region: plain `ar` is فصحى, `ar-EG` is عامية.
  static String tagOf(Locale locale) {
    if (locale.languageCode != 'ar') {
      return locale.languageCode;
    }
    return locale.countryCode == 'EG' ? 'ar-EG' : 'ar';
  }

  String get tag => tagOf(locale);

  /// Egyptian colloquial, as opposed to the standard Arabic.
  bool get isColloquial => tag == 'ar-EG';

  static const LocalizationsDelegate<L10n> delegate = _L10nDelegate();

  String t(
    String key, [
    Map<String, Object?> args = const <String, Object?>{},
  ]) {
    var value =
        strings[tag]?[key] ?? strings['ar']![key] ?? strings['en']![key] ?? key;
    args.forEach((name, replacement) {
      value = value.replaceAll('{$name}', '$replacement');
    });
    // One kind of digit on screen: Arabic-Indic in Arabic, Latin in English.
    return isArabic ? arabicDigits(value) : value;
  }

  /// Status codes come from the API; an unknown one is shown as-is rather than
  /// as a missing-translation key.
  String status(String code) {
    final key = 'status.$code';
    final String? known =
        strings[tag]?[key] ?? strings['ar']![key] ?? strings['en']![key];
    if (known != null) {
      return known;
    }
    // A code the app has no sentence for: its words, never the underscores.
    final String words = code.replaceAll('_', ' ').trim();
    if (words.isEmpty) {
      return code;
    }
    return isArabic ? words : '${words[0].toUpperCase()}${words.substring(1)}';
  }

  /// The centre's name, as the platform holds it. The app never carries a
  /// name of its own: a centre renamed in the platform is renamed here. When
  /// the platform has no name set, the app says «the centre» rather than
  /// leaving a gap where a name should be.
  String centreName(String? name) {
    final String value = (name ?? '').trim();
    return value.isEmpty ? t('common.centerFallback') : value;
  }

  static const Map<String, Map<String, String>> strings = kStrings;
}

/// The register the patient picked, carried above the navigator so every screen
/// reads it, whatever Flutter resolved the platform locale to.
class L10nScope extends InheritedWidget {
  const L10nScope({required this.tag, required super.child, super.key});

  final String tag;

  static String? tagOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<L10nScope>()?.tag;

  @override
  bool updateShouldNotify(L10nScope oldWidget) => oldWidget.tag != tag;
}

class _L10nDelegate extends LocalizationsDelegate<L10n> {
  const _L10nDelegate();

  @override
  bool isSupported(Locale locale) =>
      L10n.supportedLocales.any((l) => l.languageCode == locale.languageCode);

  @override
  Future<L10n> load(Locale locale) =>
      SynchronousFuture<L10n>(L10n(Locale(locale.languageCode)));

  @override
  bool shouldReload(_L10nDelegate old) => false;
}

/// The chosen language, remembered across launches.
class LocaleController extends ChangeNotifier {
  LocaleController({Locale? initial, SharedPreferences? prefs})
    : _locale = initial ?? const Locale('ar'),
      _prefs = prefs;

  static const String _key = 'clinicflow.locale';

  Locale _locale;
  SharedPreferences? _prefs;

  Locale get locale => _locale;

  /// 'ar' (فصحى), 'ar-EG' (عامية) or 'en'.
  String get tag => L10n.tagOf(_locale);

  bool get isArabic => _locale.languageCode == 'ar';

  static const List<String> tags = <String>['ar', 'en'];

  static Locale localeFor(String tag) {
    // A saved عامية choice is read as فصحى rather than as English: the person chose Arabic.
    if (tag == 'ar-EG') {
      return const Locale('ar');
    }
    if (tag == 'en') {
      return const Locale('en');
    }
    return const Locale('ar');
  }

  Future<void> load() async {
    _prefs ??= await SharedPreferences.getInstance();
    final saved = _prefs!.getString(_key);
    if (saved != null && tags.contains(saved)) {
      _locale = localeFor(saved);
      notifyListeners();
    }
  }

  Future<void> setTag(String tag) async {
    if (!tags.contains(tag) || tag == this.tag) {
      return;
    }
    _locale = localeFor(tag);
    notifyListeners();
    _prefs ??= await SharedPreferences.getInstance();
    await _prefs!.setString(_key, tag);
  }

  Future<void> setLocale(Locale locale) => setTag(L10n.tagOf(locale));
}
