import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import 'verification_code_page.dart';

/// Sends the patient to the code screen for their own number, and answers
/// whether the number came back confirmed.
///
/// The number is the one on the signed-in account, read at the moment the
/// button is pressed: a screen never carries its own copy of it.
Future<bool> openPhoneVerification(BuildContext context) async {
  final String phone = (AppScope.of(context).session.user?.phone ?? '').trim();
  if (phone.isEmpty) {
    return false;
  }
  final bool? done = await Navigator.of(context).push<bool>(
    MaterialPageRoute<bool>(
      builder: (_) => VerificationCodePage.forPhone(phone: phone),
    ),
  );
  if (done == true) {
    // The API accepted a code sent to this account's number: that is what
    // confirming the phone means, so the screens may say so from now on.
    AppScope.of(context).session.markPhoneConfirmed();
  }
  return done ?? false;
}

/// What a screen shows when the API says the phone is not confirmed yet: the
/// reason in one line, and the button that fixes it. Nothing else on the screen
/// is taken away — confirming is needed to book, and browsing stays open.
class PhoneVerifyBanner extends StatelessWidget {
  const PhoneVerifyBanner({
    required this.onVerify,
    this.onRetry,
    this.message,
    super.key,
  });

  final VoidCallback onVerify;
  final VoidCallback? onRetry;

  /// The sentence to show instead of the default one.
  final String? message;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.cautionSoft,
        borderRadius: BorderRadius.circular(AppRadius.field),
        border: Border.all(color: AppColors.cautionBorder),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              const Icon(
                Icons.verified_user_outlined,
                size: 18,
                color: AppColors.caution,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  message ?? l10n.t('phone.needForBooking'),
                  style: const TextStyle(
                    fontSize: 13,
                    height: 1.5,
                    color: AppColors.text,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.md),
          // The app's primary button fills its row, so the actions stack: the
          // one button that fixes the problem, and the plain retry under it.
          FilledButton(
            onPressed: onVerify,
            child: Text(l10n.t('phone.verifyCta')),
          ),
          if (onRetry != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(
                onPressed: onRetry,
                child: Text(l10n.t('common.retry')),
              ),
            ),
        ],
      ),
    );
  }
}
