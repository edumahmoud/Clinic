import 'package:flutter/material.dart';

import 'config.dart';
import 'net/api_client.dart';
import 'net/api_exception.dart';
import 'theme/app_theme.dart';

/// Who this app is for, as the platform answers it.
///
/// Nothing about the centre is baked into the code: its name, its colour and
/// its logo come from `GET /branding` at launch. A centre that renames itself,
/// picks another colour or uploads a new logo shows the change on the next
/// launch, without a new build.
class Branding {
  const Branding({
    this.providerId = '',
    this.name = '',
    this.slogan = '',
    this.color,
    this.logoUrl,
  });

  final String providerId;
  final String name;
  final String slogan;

  /// The centre's own colour, or null when the platform has none for it.
  final Color? color;

  /// The centre's logo, as a path from the API, or null when it uploaded none.
  final String? logoUrl;

  /// The branding the running app uses. Filled once at launch, before the
  /// first frame. A test that never loads it keeps the app's neutral defaults.
  static Branding current = const Branding();

  /// The centre's colour, or the app's own accent when the platform has none.
  Color get accent => color ?? AppColors.primary;

  /// Two letters for a centre with no logo: the first word's first two
  /// characters, which is what the console draws for the same centre.
  String get initials {
    final List<String> words = name
        .split(RegExp(r'\s+'))
        .where((String word) => word.trim().isNotEmpty)
        .toList(growable: false);
    if (words.isEmpty) {
      return '؟';
    }
    final String first = words.first;
    return first.length <= 2 ? first : first.substring(0, 2);
  }

  factory Branding.fromJson(Map<String, dynamic> json) {
    final String display = _text(json['display_name']);
    final String arabic = _text(json['name_ar']);
    final String english = _text(json['name_en']);
    final String name = display.isNotEmpty
        ? display
        : (arabic.isNotEmpty ? arabic : english);
    return Branding(
      providerId: _text(json['provider_id']),
      name: name,
      slogan: _text(json['slogan']),
      color: _colour(json['color']),
      logoUrl: _text(json['logo_url']).isEmpty ? null : _text(json['logo_url']),
    );
  }

  /// Reads the centre's branding. A platform that cannot answer leaves the
  /// app on its neutral defaults: no name, no colour, no logo, never a guess.
  static Future<Branding?> load(ApiClient api) async {
    try {
      final Map<String, dynamic> json = await api.get('/branding');
      return Branding.fromJson(json);
    } on ApiException {
      return null;
    }
  }

  /// Makes [branding] the app's own: the colour moves the palette, and the
  /// name and logo reach every screen through [current].
  static void apply(Branding branding) {
    current = branding;
    AppColors.applyBrand(branding.color);
    AppConfig.adoptBrandName(branding.name);
  }

  static String _text(Object? value) {
    final text = '${value ?? ''}'.trim();
    return text;
  }

  /// `#rrggbb` from the API, or null when the field is missing or malformed.
  static Color? _colour(Object? value) {
    final String text = _text(value);
    if (text.length != 7 || !text.startsWith('#')) {
      return null;
    }
    final int? rgb = int.tryParse(text.substring(1), radix: 16);
    return rgb == null ? null : Color(0xFF000000 | rgb);
  }
}
