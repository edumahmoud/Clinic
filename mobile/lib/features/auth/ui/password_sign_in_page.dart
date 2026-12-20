import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/errors.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/phone.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import 'auth_frame.dart';
import 'auth_language_switch.dart';
import 'sign_in_page.dart';
import 'register_page.dart';

/// The way in. A patient opens it with the number and the password they chose
/// when they registered: that door works whatever the message provider is doing,
/// so it is the one shown first.
///
/// The code on WhatsApp is still here, one tap away and labelled as the optional
/// door it is. When the provider refuses to send, the screen says the code could
/// not be sent right now and this is the door that works.
class PasswordSignInPage extends StatefulWidget {
  const PasswordSignInPage({super.key});

  @override
  State<PasswordSignInPage> createState() => _PasswordSignInPageState();
}

class _PasswordSignInPageState extends State<PasswordSignInPage> {
  final _formKey = GlobalKey<FormState>();
  final _phone = TextEditingController();
  final _password = TextEditingController();
  String? _error;
  bool _obscure = true;

  @override
  void dispose() {
    _phone.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }
    setState(() => _error = null);
    final session = AppScope.of(context).session;
    try {
      await session.signInWithPassword(
        phone: toE164(_phone.text) ?? _phone.text,
        password: _password.text,
      );
      if (mounted) {
        Navigator.of(context).popUntil((route) => route.isFirst);
      }
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _error = describeFailure(context, error));
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final session = AppScope.of(context).session;

    return AuthScaffold(
      title: l10n.t('auth.signIn'),
      subtitle: l10n.t('auth.signInSubtitle'),
      topAction: const AuthLanguageSwitch(),
      children: <Widget>[
        Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              AuthField(
                label: l10n.t('auth.phone'),
                icon: Icons.smartphone_rounded,
                controller: _phone,
                hint: kPhoneHint,
                textDirection: TextDirection.ltr,
                keyboardType: TextInputType.phone,
                textInputAction: TextInputAction.next,
                inputFormatters: const <TextInputFormatter>[
                  PhoneDigitsFormatter(),
                ],
                autofillHints: const <String>[AutofillHints.telephoneNumber],
                validator: (value) {
                  if ((value ?? '').trim().isEmpty) {
                    return l10n.t('common.required');
                  }
                  if (!isEgyptianMobile(value!)) {
                    return l10n.t('auth.phoneInvalid');
                  }
                  return null;
                },
              ),
              const SizedBox(height: AppSpacing.lg),
              AuthField(
                label: l10n.t('auth.password'),
                icon: Icons.lock_outline_rounded,
                controller: _password,
                obscure: _obscure,
                textInputAction: TextInputAction.done,
                onSubmitted: (_) => _submit(),
                autofillHints: const <String>[AutofillHints.password],
                suffix: IconButton(
                  onPressed: () => setState(() => _obscure = !_obscure),
                  icon: Icon(
                    _obscure
                        ? Icons.visibility_outlined
                        : Icons.visibility_off_outlined,
                    size: 20,
                    color: AppColors.subtle,
                  ),
                ),
                validator: (value) => (value == null || value.isEmpty)
                    ? l10n.t('common.required')
                    : null,
              ),
              if (_error != null) ...<Widget>[
                const SizedBox(height: AppSpacing.md),
                AuthInlineError(message: _error!),
              ],
            ],
          ),
        ),
        AuthPillButton(
          label: l10n.t('auth.signInCta'),
          busy: session.busy,
          onPressed: _submit,
        ),
        // The other door, named as what it is: a code on WhatsApp, optional.
        AuthTextLink(
          label: l10n.t('auth.codeOptional'),
          onPressed: () => Navigator.of(context).push(
            MaterialPageRoute<void>(builder: (_) => const SignInPage()),
          ),
        ),
      ],
      footerSpace: 36,
      footer: AuthFooter(
        prompt: l10n.t('auth.noAccount'),
        action: l10n.t('auth.register'),
        onTap: () => Navigator.of(
          context,
        ).push(MaterialPageRoute<void>(builder: (_) => const RegisterPage())),
      ),
    );
  }
}
