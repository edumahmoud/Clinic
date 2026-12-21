import '../../../core/time.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../data/notifications_repository.dart';

/// What an in-app notification says, in the patient's language.
///
/// The API stores the event and the facts around it — which appointment, what
/// it changed to, when it is — and the app writes the sentence. A code such as
/// `appointment.cancelled` is never shown as it is: an event the app does not
/// know reads as "a message from the centre".
class NotificationText {
  const NotificationText({required this.title, this.body});

  final String title;
  final String? body;

  factory NotificationText.of(
    AppNotification item,
    L10n l10n,
    String language,
    String locale,
  ) {
    // The API's own words win when it sends any: the clinic wrote them.
    final String own = item.title(language);
    final String? ownBody = item.body(language);
    if (own.isNotEmpty) {
      return NotificationText(title: own, body: ownBody);
    }

    final String? when = _startsAt(item, locale);
    String body() {
      final parts = <String>[
        if (when != null) when,
        if (_reference(item) != null)
          l10n.t('notifications.reference', <String, Object?>{
            'value': _reference(item)!,
          }),
      ];
      return parts.join(' · ');
    }

    // A visit the centre cancelled is the doctor apologising, not the patient
    // changing their mind: the event says who cancelled it.
    final String? status = item.payload['status'] is String
        ? (item.payload['status'] as String)
        : null;
    final bool byClinic = status == 'cancelled_by_provider';

    final String key = switch (item.eventType) {
      'appointment.booked' => 'notifications.booked',
      'appointment.approved' => 'notifications.approved',
      'appointment.rejected' => 'notifications.rejected',
      'appointment.cancelled' =>
        byClinic ? 'notifications.apology' : 'notifications.cancelled',
      'appointment.rescheduled' => 'notifications.rescheduled',
      'appointment.checked_in' => 'notifications.checkedIn',
      'appointment.started' => 'notifications.started',
      'appointment.completed' => 'notifications.completed',
      'appointment.no_show' => 'notifications.noShow',
      'payment.recorded' => 'notifications.paymentRecorded',
      'payment.refunded' => 'notifications.paymentRefunded',
      'obligation.voided' => 'notifications.obligationVoided',
      'medical_record.written' => 'notifications.recordWritten',
      _ => 'notifications.generic',
    };

    // A reminder is one event type with the hours inside it: the sentence
    // follows the number the centre chose, not a name of ours.
    if (item.eventType == 'appointment.reminder') {
      final int? hours = _hours(item);
      final String title = hours == 2
          ? l10n.t('notifications.reminderTwoHours')
          : hours == null
          ? l10n.t('notifications.reminder')
          : l10n.t('notifications.reminderHours', <String, Object?>{
              'hours': '$hours',
            });
      final String line = <String>[
        if (when != null) when,
        if (_payloadText(item, 'doctor_name') != null)
          _payloadText(item, 'doctor_name')!,
        if (_payloadText(item, 'branch_name') != null)
          _payloadText(item, 'branch_name')!,
      ].join(' · ');
      return NotificationText(title: title, body: line.isEmpty ? null : line);
    }

    final String line = body();
    return NotificationText(
      title: l10n.t(key),
      body: line.isEmpty ? null : line,
    );
  }

  static int? _hours(AppNotification item) {
    final Object? raw = item.payload['hours_before'];
    if (raw is int) {
      return raw;
    }
    return int.tryParse('${raw ?? ''}');
  }

  static String? _payloadText(AppNotification item, String key) {
    final Object? raw = item.payload[key];
    return raw is String && raw.trim().isNotEmpty ? raw.trim() : null;
  }

  /// The visit's own time, when the event carries one.
  static String? _startsAt(AppNotification item, String locale) {
    final Object? raw = item.payload['starts_at'];
    if (raw is! String || raw.trim().isEmpty) {
      return null;
    }
    final DateTime? at = tryParseApiInstant(raw);
    return at == null ? null : formatDayTime(at, locale);
  }

  static String? _reference(AppNotification item) {
    final Object? raw = item.payload['booking_reference'];
    if (raw is String && raw.trim().isNotEmpty) {
      return raw.trim();
    }
    return null;
  }
}
