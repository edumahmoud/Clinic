import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import 'auth_frame.dart';

/// The language door on an auth screen: the same two choices the account page
/// offers, in a sheet, so the very first screen can be read in the patient's own
/// language.
class AuthLanguageSwitch extends StatelessWidget {
  const AuthLanguageSwitch({super.key});

  @override
  Widget build(BuildContext context) {
    final controller = AppScope.of(context).locale;
    final l10n = L10n.of(context);
    return AuthLanguageButton(onTap: () => _pick(context, controller, l10n));
  }

  void _pick(BuildContext context, LocaleController controller, L10n l10n) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(
          top: Radius.circular(AppRadius.card),
        ),
      ),
      builder: (BuildContext sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Padding(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.lg,
                AppSpacing.lg,
                AppSpacing.lg,
                AppSpacing.sm,
              ),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(
                  l10n.t('account.language'),
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w700,
                    color: AppColors.text,
                  ),
                ),
              ),
            ),
            for (final MapEntry<String, String> option
                in <MapEntry<String, String>>[
                  // One Arabic: فصحى. A second register here was a door that
                  // led nowhere - the controller refused the tag and the sheet
                  // closed with the screen unchanged.
                  MapEntry<String, String>('ar', l10n.t('account.arabicFusha')),
                  MapEntry<String, String>('en', l10n.t('account.english')),
                ])
              ListTile(
                title: Text(
                  option.value,
                  style: const TextStyle(fontSize: 14, color: AppColors.text),
                ),
                trailing: controller.tag == option.key
                    ? Icon(Icons.check_rounded, color: AppColors.primary)
                    : null,
                onTap: () {
                  controller.setTag(option.key);
                  Navigator.of(sheetContext).pop();
                },
              ),
            const SizedBox(height: AppSpacing.sm),
          ],
        ),
      ),
    );
  }
}
