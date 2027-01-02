import 'dart:convert';
import 'dart:io' show HttpClient, HttpClientRequest, HttpClientResponse;
import 'dart:typed_data';

import 'package:flutter/material.dart';

import 'config.dart';
import 'media.dart';
import 'storage/cache_store.dart';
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

  // ---------------------------------------------------------------- the copy
  // The phone keeps the last answer, so a launch paints the centre's name,
  // colour and mark on the first frame instead of a blank band that fills in a
  // second later. The network still answers every launch; this is what the
  // screen shows while it does.
  static const String _payloadKey = 'branding.payload';
  static const String _logoKey = 'branding.logo';

  // Both pictures the app draws: the ordinary logo (the header and the launch
  // panel's fallback) and the cut-out one the auth band wears. They are two
  // addresses, so they are two entries - a cache that covered only one of them
  // left the other downloading its bytes on every open.
  static final Map<String, Uint8List> _logoBytes = <String, Uint8List>{};

  /// The logo's bytes, when this phone already has the picture at [address].
  static Uint8List? logoBytesFor(String? address) {
    final String key = (address ?? '').trim();
    if (key.isEmpty) {
      return null;
    }
    return _logoBytes[key];
  }

  /// The addresses this phone holds a picture for.
  static List<String> get cachedLogoAddresses => _logoBytes.keys.toList(growable: false);

  /// What this phone kept from the last launch, or null on a first run.
  static Future<Branding?> readCache(CacheStore cache) async {
    try {
      final CacheEntry? entry = await cache.read(_payloadKey);
      final Object? data = entry?.data;
      if (data is! Map<String, dynamic>) {
        return null;
      }
      final Branding branding = Branding.fromJson(data);
      if (branding.providerId.trim().isEmpty) {
        return null;
      }
      final CacheEntry? logo = await cache.read(_logoKey);
      final Object? logoData = logo?.data;
      if (logoData is Map<String, dynamic>) {
        final Object? pictures = logoData['pictures'];
        if (pictures is Map<String, dynamic>) {
          pictures.forEach((String address, Object? encoded) {
            final String text = '${encoded ?? ''}'.trim();
            if (address.trim().isNotEmpty && text.isNotEmpty) {
              _logoBytes[address] = base64Decode(text);
            }
          });
        }
      }
      return branding;
    } catch (_) {
      return null;
    }
  }

  /// Keeps this answer, and the logo it names, for the next launch.
  static Future<void> keep(CacheStore? cache, Branding branding) async {
    if (cache == null) {
      return;
    }
    try {
      await cache.put(_payloadKey, branding.toJson());
      // Every address this branding names: the ordinary logo and the cut-out.
      final Set<String> addresses = <String>{
        for (final bool onColour in <bool>[false, true])
          if ((mediaUrl(branding.logoFor(onColour: onColour)) ?? '').isNotEmpty)
            mediaUrl(branding.logoFor(onColour: onColour))!,
      };
      final Map<String, Object?> pictures = <String, Object?>{};
      for (final String address in addresses) {
        Uint8List? bytes = _logoBytes[address];
        if (bytes == null || bytes.isEmpty) {
          bytes = await _download(address);
        }
        if (bytes == null || bytes.isEmpty) {
          continue;
        }
        _logoBytes[address] = bytes;
        pictures[address] = base64Encode(bytes);
      }
      // A logo the centre replaced leaves the phone: the addresses it no longer
      // names are dropped, so the old picture cannot come back from disk.
      _logoBytes.removeWhere((String address, _) => !addresses.contains(address));
      if (pictures.isNotEmpty) {
        await cache.put(_logoKey, <String, Object?>{'pictures': pictures});
      }
    } catch (_) {
      // A phone that cannot keep it still runs: the next launch asks again.
    }
  }

  static Future<Uint8List?> _download(String address) async {
    final HttpClient client = HttpClient()
      ..connectionTimeout = const Duration(seconds: 10);
    try {
      final HttpClientRequest request = await client.getUrl(Uri.parse(address));
      final HttpClientResponse response = await request.close();
      if (response.statusCode != 200) {
        return null;
      }
      final List<int> bytes = <int>[];
      await for (final List<int> chunk in response) {
        bytes.addAll(chunk);
      }
      return Uint8List.fromList(bytes);
    } catch (_) {
      return null;
    } finally {
      client.close(force: true);
    }
  }

  /// The fields as the API named them, so the copy on the phone is the same
  /// shape as the answer it came from.
  Map<String, dynamic> toJson() => <String, dynamic>{
    'provider_id': providerId,
    'name_ar': name,
    'name_en': name,
    'display_name': name,
    'slogan': slogan,
    'color': color == null ? null : _hex(color!),
    'secondary_color': secondaryColor == null ? null : _hex(secondaryColor!),
    'logo_url': logoUrl,
    'logo_transparent_url': logoTransparentUrl,
  };

  static String _hex(Color colour) {
    final int value = colour.toARGB32() & 0xFFFFFF;
    return '#${value.toRadixString(16).padLeft(6, '0')}';
  }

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
  static Future<Branding?> load(ApiClient api, {CacheStore? cache}) async {
    final String centre = AppConfig.centerProviderId.trim();

    try {
      final Map<String, dynamic> json = await api.get(
        '/branding',
        query: centre.isEmpty ? null : <String, String>{'provider': centre},
      );
      final Branding branding = Branding.fromJson(json);
      await keep(cache, branding);
      return branding;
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
    CacheStore? cache,
  }) async {
    final DateTime? asked = _lastAsked;

    if (!force &&
        asked != null &&
        DateTime.now().difference(asked) < minGap) {
      return false;
    }

    final Branding? branding = await load(api, cache: cache);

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

  /// The palette a launch paints: the freshest answer, else the one this phone
  /// kept, else the app's own unbranded palette.
  ///
  /// A read that failed is not a centre without a colour. The phone keeps the
  /// last answer for exactly this moment, and painting the failure palette over
  /// it turned a working app teal because a server was slow or down once. The
  /// unbranded palette belongs to a phone that has never heard who its centre
  /// is, and to that phone only.
  static void applyLaunch({Branding? kept, Branding? fresh}) {
    if (fresh != null) {
      apply(fresh);
      return;
    }
    if (kept != null) {
      apply(kept);
      return;
    }
    AppColors.useUnbrandedPalette();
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
