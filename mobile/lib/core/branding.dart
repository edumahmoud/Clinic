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
    this.secondaryColor,
    this.logoUrl,
    this.logoTransparentUrl,
  });

  final String providerId;
  final String name;
  final String slogan;

  /// The centre's own colour, or null when the platform has none for it.
  final Color? color;

  /// The centre's second colour: the one it picked to sit beside the first.
  /// Null when the platform has none, and then a surface asks for
  /// [secondaryAccent] and gets the app's own.
  final Color? secondaryColor;

  /// The centre's logo, as a path from the API, or null when it uploaded none.
  final String? logoUrl;

  /// The same logo with its background taken out, when the platform made one.
  ///
  /// A logo on a white square reads as a white square on a coloured surface: the
  /// cut-out is what belongs there. The platform generates it when the logo is
  /// uploaded, so a centre that uploaded before that existed answers nothing here
  /// and keeps the ordinary logo.
  final String? logoTransparentUrl;

  /// The logo for the surface it sits on: the cut-out on a coloured one, the
  /// ordinary logo on a light one, and never a blank where a picture belongs.
  String? logoFor({bool onColour = false}) {
    final String? transparent = (logoTransparentUrl ?? '').trim().isEmpty
        ? null
        : logoTransparentUrl;

    return onColour && transparent != null ? transparent : logoUrl;
  }

  /// The branding the running app uses. Filled once at launch, before the
  /// first frame. A test that never loads it keeps the app's neutral defaults.
  static Branding current = const Branding();

  /// Bumped whenever [current] changes, so the app repaints the palette and the
  /// titles it draws from it. A centre can change its colour and its logo while
  /// the phone is in a pocket; the app reads them again when it comes back.
  static final ValueNotifier<int> revision = ValueNotifier<int>(0);

  /// When the platform was last asked who this app is for, so a phone that comes
  /// back to the foreground twenty times in a minute asks once.
  static DateTime? _lastAsked;

  /// The centre's colour, or the app's own accent when the platform has none.
  Color get accent => color ?? AppColors.primary;

  /// The centre's second colour, or the app's own when the platform has none.
  Color get secondaryAccent => secondaryColor ?? AppColors.secondary;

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
      secondaryColor: _colour(json['secondary_color']),
      logoUrl: _text(json['logo_url']).isEmpty ? null : _text(json['logo_url']),
      logoTransparentUrl: _text(json['logo_transparent_url']).isEmpty
          ? null
          : _text(json['logo_transparent_url']),
    );
  }

  /// Reads the centre's branding. A platform that cannot answer leaves the
  /// app on its neutral defaults: no name, no colour, no logo, never a guess.
  ///
  /// A build belongs to one centre, so it names it: the answer is that centre's
  /// face even on a deployment that serves several. A build that names no centre
  /// asks without one and takes the answer the platform gives.
  static Future<Branding?> load(ApiClient api) async {
    final String centre = AppConfig.centerProviderId.trim();

    try {
      final Map<String, dynamic> json = await api.get(
        '/branding',
        query: centre.isEmpty ? null : <String, String>{'provider': centre},
      );
      return Branding.fromJson(json);
    } on ApiException {
      return null;
    } finally {
      _lastAsked = DateTime.now();
    }
  }

  /// Reads the branding again, at most once every [minGap] unless [force].
  ///
  /// The first read happens before the first frame and can fail - a phone that
  /// opens the app in a lift, or a server that answers slowly - and a single
  /// failure used to leave the app on its fallback for the rest of the session.
  /// This is the retry: called when the app comes back to the foreground, and
  /// right after a launch that could not read the centre.
  static Future<bool> refresh(
    ApiClient api, {
    bool force = false,
    Duration minGap = const Duration(minutes: 1),
  }) async {
    final DateTime? asked = _lastAsked;

    if (!force &&
        asked != null &&
        DateTime.now().difference(asked) < minGap) {
      return false;
    }

    final Branding? branding = await load(api);

    if (branding == null) {
      return false;
    }

    apply(branding);
    return true;
  }

  /// Whether the platform has told this app who it is for.
  static bool get isKnown => current.providerId.trim().isNotEmpty;

  /// Makes [branding] the app's own: the colour moves the palette, and the
  /// name and logo reach every screen through [current].
  static void apply(Branding branding) {
    current = branding;
    AppColors.applyBrand(branding.color);
    AppConfig.adoptBrandName(branding.name);
    revision.value++;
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
