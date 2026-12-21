import 'package:clinicflow/core/errors.dart';
import 'package:clinicflow/core/i18n/l10n.dart';
import 'package:clinicflow/core/net/api_exception.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_backend.dart';
import 'support/harness.dart';

/// Every reason the API can send has a sentence of its own. The app translates
/// the reason; it never invents one, and it never blames the patient's number
/// for something the provider did.
void main() {
  Future<Map<String, String>> sentences(WidgetTester tester) async {
    final harness = Harness(backend: FakeBackend());
    await harness.signIn();
    final Map<String, String> out = <String, String>{};
    await tester.pumpWidget(
      harness.screen(
        Builder(
          builder: (BuildContext context) {
            for (final String reason in <String>[
              'phone_invalid',
              'credentials_invalid',
              'account_inactive',
              'staff_account',
              'too_many_attempts',
              'code_recently_sent',
              'code_limit_reached',
              'code_attempts_exhausted',
              'code_expired',
              'channel_disabled',
              'provider_credit_exhausted',
              'provider_rate_limited',
              'provider_unavailable',
              'provider_refused',
              'code_not_sent',
              'delivery_unknown',
              'provider_number_unreachable',
            ]) {
              out[reason] = describeFailure(
                context,
                ApiException(statusCode: 422, message: 'x', reason: reason),
              );
            }
            return const SizedBox.shrink();
          },
        ),
      ),
    );
    await tester.pumpAndSettle();
    return out;
  }

  testWidgets('a provider refusal is never the number\'s fault', (tester) async {
    final Map<String, String> byReason = await sentences(tester);
    final String numberMessage = L10n.strings['ar']!['auth.whatsappUnreachable']!;
    for (final String reason in <String>[
      'provider_credit_exhausted',
      'provider_rate_limited',
      'provider_unavailable',
      'provider_refused',
      'code_not_sent',
      'delivery_unknown',
    ]) {
      expect(byReason[reason], isNot(numberMessage), reason: reason);
    }
    // The one reason that is about the number says so.
    expect(byReason['provider_number_unreachable'], numberMessage);
  });

  testWidgets('each limit says what to do next', (tester) async {
    final Map<String, String> byReason = await sentences(tester);
    final Map<String, String> ar = L10n.strings['ar']!;
    expect(byReason['code_recently_sent'], ar['auth.codeRecentlySent']);
    expect(byReason['code_limit_reached'], ar['auth.codeLimitReached']);
    expect(byReason['code_attempts_exhausted'], ar['auth.codeAttemptsExhausted']);
    expect(byReason['code_expired'], ar['auth.codeExpired']);
    expect(byReason['credentials_invalid'], ar['auth.credentialsInvalid']);
    expect(byReason['staff_account'], ar['auth.staffAccount']);
  });

  testWidgets('a reason the app does not know is not turned into a cause', (
    tester,
  ) async {
    final Map<String, String> byReason = await sentences(tester);
    final String numberMessage = L10n.strings['ar']!['auth.whatsappUnreachable']!;
    // An unknown reason falls to the status code's own sentence, never to the
    // number.
    expect(byReason['phone_invalid'], isNot(numberMessage));
  });
}
