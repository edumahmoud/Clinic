import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

/// A small JSON cache, so a screen opened with no connection still shows the
/// last answer it had instead of an error page.
abstract class CacheStore {
  Future<void> put(String key, Object? value);

  Future<CacheEntry?> read(String key);

  Future<void> clear();
}

class CacheEntry {
  const CacheEntry({required this.data, required this.storedAt});

  final Object? data;
  final DateTime storedAt;
}

class PrefsCacheStore implements CacheStore {
  PrefsCacheStore({SharedPreferences? prefs}) : _prefs = prefs;

  static const String _prefix = 'clinicflow.cache.';

  SharedPreferences? _prefs;

  Future<SharedPreferences> get _instance async =>
      _prefs ??= await SharedPreferences.getInstance();

  @override
  Future<void> put(String key, Object? value) async {
    final prefs = await _instance;
    await prefs.setString(
      '$_prefix$key',
      jsonEncode(<String, Object?>{
        'at': DateTime.now().toUtc().toIso8601String(),
        'data': value,
      }),
    );
  }

  @override
  Future<CacheEntry?> read(String key) async {
    final prefs = await _instance;
    final raw = prefs.getString('$_prefix$key');
    if (raw == null) {
      return null;
    }
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! Map<String, dynamic>) {
        return null;
      }
      final at = DateTime.tryParse('${decoded['at']}');
      return CacheEntry(
        data: decoded['data'],
        storedAt: at ?? DateTime.now().toUtc(),
      );
    } on FormatException {
      return null;
    }
  }

  @override
  Future<void> clear() async {
    final prefs = await _instance;
    for (final key in prefs.getKeys().where((k) => k.startsWith(_prefix))) {
      await prefs.remove(key);
    }
  }
}

class MemoryCacheStore implements CacheStore {
  final Map<String, CacheEntry> _entries = <String, CacheEntry>{};

  @override
  Future<void> put(String key, Object? value) async {
    _entries[key] = CacheEntry(data: value, storedAt: DateTime.now().toUtc());
  }

  @override
  Future<CacheEntry?> read(String key) async => _entries[key];

  @override
  Future<void> clear() async => _entries.clear();
}
