import 'package:flutter/foundation.dart';

import '../../../core/net/api_client.dart';

/// One entry in the patient's inbox.
///
/// The API writes the sentence for the event and stores it with it: the app
/// shows those words in the language the screen is in, and never makes up a
/// sentence of its own for something that happened at the clinic.
class AppNotification {
  const AppNotification({
    required this.id,
    required this.eventType,
    required this.createdAt,
    this.readAt,
    this.titleAr,
    this.titleEn,
    this.bodyAr,
    this.bodyEn,
    this.appointmentId,
    this.payload = const <String, dynamic>{},
  });

  final String id;
  final String eventType;
  final DateTime? createdAt;
  final String? readAt;
  final String? titleAr;
  final String? titleEn;
  final String? bodyAr;
  final String? bodyEn;

  /// The booking this notification is about, when it is about one.
  final String? appointmentId;
  final Map<String, dynamic> payload;

  bool get isRead => readAt != null;

  /// The title in the language the screen is in, falling back to the other one
  /// rather than to nothing.
  String title(String languageCode) => _pick(
    languageCode == 'en' ? titleEn : titleAr,
    languageCode == 'en' ? titleAr : titleEn,
    _text(payload['title']),
    _text(payload['message']),
  );

  /// The line under the title, when the API wrote one.
  String? body(String languageCode) {
    final text = _pickNullable(
      languageCode == 'en' ? bodyEn : bodyAr,
      languageCode == 'en' ? bodyAr : bodyEn,
      _text(payload['body']),
      _text(payload['message']),
    );
    // The same sentence twice is one sentence.
    if (text == null || text == title(languageCode)) {
      return null;
    }
    return text;
  }

  factory AppNotification.fromJson(Map<String, dynamic> json) {
    final payload = json['payload'] is Map<String, dynamic>
        ? json['payload'] as Map<String, dynamic>
        : const <String, dynamic>{};
    final nested = payload['data'] is Map<String, dynamic>
        ? payload['data'] as Map<String, dynamic>
        : const <String, dynamic>{};
    return AppNotification(
      id: '${json['id']}',
      eventType: '${json['event_type'] ?? json['type'] ?? ''}',
      createdAt: DateTime.tryParse('${json['created_at'] ?? ''}')?.toLocal(),
      readAt: json['read_at'] as String?,
      titleAr: _text(json['title_ar']) ?? _text(payload['title_ar']),
      titleEn: _text(json['title_en']) ?? _text(payload['title_en']),
      bodyAr: _text(json['body_ar']) ?? _text(payload['body_ar']),
      bodyEn: _text(json['body_en']) ?? _text(payload['body_en']),
      appointmentId:
          _text(json['appointment_id']) ??
          _text(payload['appointment_id']) ??
          _text(nested['appointment_id']),
      payload: payload,
    );
  }

  /// The sentence the API stored with the event, when it stored one.
  String? get message => _pickNullable(
    _text(payload['message']),
    _text(payload['title']),
    _text(payload['body']),
    null,
  );
}

String? _text(Object? value) {
  if (value is String && value.trim().isNotEmpty) {
    return value.trim();
  }
  return null;
}

String _pick(String? first, String? second, String? third, String? fourth) =>
    _pickNullable(first, second, third, fourth) ?? '';

String? _pickNullable(
  String? first,
  String? second,
  String? third,
  String? fourth,
) => first ?? second ?? third ?? fourth;

/// One page of the inbox, and whether there is more behind it.
class NotificationPage {
  const NotificationPage({required this.items, required this.hasMore, this.unread});

  final List<AppNotification> items;
  final bool hasMore;

  /// The count the API reports, when it reports one.
  final int? unread;
}

class NotificationsRepository {
  NotificationsRepository(this._api);

  final ApiClient _api;

  /// Counts the moments the inbox changed behind the screen's back: a push that
  /// arrived while the app was open, a visit the centre touched. The screen
  /// watches it and reloads; without it a notification that reached the phone
  /// stayed out of the list until the app was restarted.
  final ValueNotifier<int> revision = ValueNotifier<int>(0);

  void signalChange() => revision.value++;

  /// Tells the API which phone this account's notifications should reach.
  ///
  /// The account is the signed-in one - there is no user id in the body - so a
  /// phone that signs in as somebody else moves to them on the next launch.
  Future<void> registerDeviceToken(String token, {String platform = 'android'}) async {
    await _api.post(
      '/me/device-tokens',
      body: <String, dynamic>{'token': token, 'platform': platform},
    );
  }

  /// What this account wants pushed, per category, as the API holds it.
  ///
  /// A category with no row reads as its default, so the answer always covers every
  /// category the API offers - the screen never has to guess what a missing row means.
  Future<Map<String, bool>> preferences() async {
    final answer = await _api.get('/auth/me/notifications/preferences');
    final List<dynamic> rows = answer['preferences'] is List<dynamic>
        ? answer['preferences'] as List<dynamic>
        : const <dynamic>[];
    final Map<String, bool> result = <String, bool>{};
    for (final dynamic raw in rows) {
      if (raw is! Map<String, dynamic>) {
        continue;
      }
      if ('${raw['channel']}' != 'push') {
        continue;
      }
      result['${raw['category']}'] = raw['enabled'] == true;
    }
    return result;
  }

  /// One switch, one row: the sender reads it before it sends anything.
  Future<void> savePreference({
    required String category,
    required bool enabled,
    String channel = 'push',
  }) async {
    await _api.patch(
      '/auth/me/notifications/preferences',
      body: <String, dynamic>{
        'preferences': <Map<String, dynamic>>[
          <String, dynamic>{
            'category': category,
            'channel': channel,
            'enabled': enabled,
          },
        ],
      },
    );
  }

  /// Stops this phone receiving the account's notifications.
  ///
  /// Sent on the way out of an account: the next person to sign in on this phone
  /// must not be told about the last one's visits.
  Future<void> forgetDeviceToken(String token) async {
    await _api.delete(
      '/me/device-tokens',
      body: <String, dynamic>{'token': token},
    );
  }

  Future<NotificationPage> list({int page = 1}) async {
    final json = await _api.get(
      '/me/notifications',
      query: page > 1 ? <String, String>{'page': '$page'} : null,
    );
    final data = json['data'];
    final items = data is List
        ? data
              .whereType<Map<String, dynamic>>()
              .map(AppNotification.fromJson)
              .toList(growable: false)
        : const <AppNotification>[];
    final meta = json['meta'] is Map<String, dynamic>
        ? json['meta'] as Map<String, dynamic>
        : const <String, dynamic>{};
    final current = int.tryParse('${meta['current_page'] ?? ''}') ?? page;
    final last = int.tryParse('${meta['last_page'] ?? ''}');
    return NotificationPage(
      items: items,
      hasMore: last == null ? false : current < last,
      // The API calls it `unread`; an older shape called it `unread_count`.
      unread: int.tryParse(
        '${meta['unread'] ?? meta['unread_count'] ?? ''}',
      ),
    );
  }

  /// The number waiting on the account screen: the first page's unread ones,
  /// or the API's own count when it sends one.
  Future<int> unreadCount() async {
    final page = await list();
    return page.unread ??
        page.items.where((AppNotification item) => !item.isRead).length;
  }

  Future<void> markAllRead() => _api.post('/me/notifications/read-all');

  Future<void> markRead(String id) =>
      _api.post('/me/notifications/$id/read');

  /// Takes one notification out of the patient's inbox. The centre's record of
  /// what it sent is untouched: this deletes his copy, not the campaign.
  Future<void> delete(String id) => _api.delete('/me/notifications/$id');

  /// Empties the inbox for this account.
  Future<void> clearAll() => _api.delete('/me/notifications');
}
