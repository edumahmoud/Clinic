import '../../../core/net/api_client.dart';

/// One entry in the patient's inbox.
class AppNotification {
  const AppNotification({
    required this.id,
    required this.eventType,
    required this.createdAt,
    this.readAt,
    this.payload = const <String, dynamic>{},
  });

  final String id;
  final String eventType;
  final DateTime? createdAt;
  final String? readAt;
  final Map<String, dynamic> payload;

  bool get isRead => readAt != null;

  factory AppNotification.fromJson(Map<String, dynamic> json) =>
      AppNotification(
        id: '${json['id']}',
        eventType: '${json['event_type']}',
        createdAt: DateTime.tryParse('${json['created_at'] ?? ''}')?.toLocal(),
        readAt: json['read_at'] as String?,
        payload: json['payload'] is Map<String, dynamic>
            ? json['payload'] as Map<String, dynamic>
            : const <String, dynamic>{},
      );

  /// The sentence the API stored with the event, when it stored one.
  String? get message {
    final value = payload['message'] ?? payload['title'] ?? payload['body'];
    return value is String && value.trim().isNotEmpty ? value : null;
  }
}

class NotificationsRepository {
  NotificationsRepository(this._api);

  final ApiClient _api;

  Future<List<AppNotification>> list() async {
    final json = await _api.get('/me/notifications');
    final data = json['data'];
    if (data is! List) {
      return const <AppNotification>[];
    }
    return data
        .whereType<Map<String, dynamic>>()
        .map(AppNotification.fromJson)
        .toList(growable: false);
  }

  Future<void> markAllRead() => _api.post('/me/notifications/read-all');
}
