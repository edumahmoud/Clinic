import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_field.dart';
import 'registration_verification_page.dart';

/// A new patient account: a name, a mobile number and a password. The API
/// writes the account and its patient record and signs the person in, so they
/// land in the app rather than back on a form.
class RegisterPage extends StatefulWidget {
  const RegisterPage({super.key});

  @override
  State<RegisterPage> createState() => _RegisterPageState();
}

class _RegisterPageState extends State<RegisterPage> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  String? _error;
  bool _obscure = true;

  @override
  void dispose() {
    _name.dispose();
    _phone.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }
    setState(() => _error = null);
    final scope = AppScope.of(context);
    final name = _name.text.trim();
    final phone = _phone.text.trim();
    final password = _password.text;
    try {
      // Nothing is written yet: the API sends a code, and the account only
      // exists once that code comes back on the next screen.
      final challenge = await scope.session.startRegistration(
        name: name,
        phone: phone,
        password: password,
      );
      if (!mounted) {
        return;
      }
      await Navigator.of(context).push(
        MaterialPageRoute<void>(
          builder: (_) => RegistrationVerificationPage(
            phone: challenge.phone,
            expiresInSeconds: challenge.expiresInSeconds,
            devCode: challenge.demoCode,
            onVerify: (String code) => scope.session.completeRegistration(
              phone: challenge.phone,
              code: code,
            ),
            onResend: () => scope.session.startRegistration(
              name: name,
              phone: phone,
              password: password,
            ),
          ),
        ),
      );
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _error = error.fieldErrors.isNotEmpty
          ? error.fieldErrors.values.first.first
          : error.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final session = AppScope.of(context).session;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('auth.register'))),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(AppSpacing.xl),
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                Text(
                  l10n.t('auth.registerTitle'),
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                const SizedBox(height: AppSpacing.xs),
                Text(
                  l10n.t('auth.registerSubtitle'),
                  style: const TextStyle(fontSize: 13, color: AppColors.muted),
                ),
                const SizedBox(height: AppSpacing.xl),
                AppField(
                  label: l10n.t('auth.fullName'),
                  controller: _name,
                  textInputAction: TextInputAction.next,
                  autofillHints: const <String>[AutofillHints.name],
                  validator: (value) => (value == null || value.trim().length < 2)
                      ? l10n.t('common.required')
                      : null,
                ),
                const SizedBox(height: AppSpacing.lg),
                AppField(
                  label: l10n.t('auth.phone'),
                  controller: _phone,
                  hint: l10n.t('auth.phoneHint'),
                  prefixText: '+20 ',
                  textDirection: TextDirection.ltr,
                  keyboardType: TextInputType.phone,
                  textInputAction: TextInputAction.next,
                  autofillHints: const <String>[AutofillHints.telephoneNumber],
                  validator: (value) {
                    final digits = (value ?? '').replaceAll(RegExp(r'\D'), '');
                    if (digits.isEmpty) {
                      return l10n.t('common.required');
                    }
                    if (digits.length < 8) {
                      return l10n.t('auth.phoneInvalid');
                    }
                    return null;
                  },
                ),
                const SizedBox(height: AppSpacing.lg),
                AppField(
                  label: l10n.t('auth.password'),
                  controller: _password,
                  hint: l10n.t('auth.passwordRule'),
                  obscure: _obscure,
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  autofillHints: const <String>[AutofillHints.newPassword],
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
                  validator: (value) => (value == null || value.length < 12)
                      ? l10n.t('common.shortPassword')
                      : null,
                ),
                const SizedBox(height: AppSpacing.lg),
                AppField(
                  label: l10n.t('auth.confirmPassword'),
                  controller: _confirm,
                  obscure: _obscure,
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  autofillHints: const <String>[AutofillHints.newPassword],
                  validator: (value) => value != _password.text
                      ? l10n.t('auth.passwordMismatch')
                      : null,
                ),
                if (_error != null) ...<Widget>[
                  const SizedBox(height: AppSpacing.md),
                  Text(
                    _error!,
                    style: const TextStyle(fontSize: 13, color: AppColors.danger),
                  ),
                ],
                const SizedBox(height: AppSpacing.xl),
                FilledButton(
                  onPressed: session.busy ? null : _submit,
                  child: session.busy
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator(
                            strokeWidth: 2,
                            color: Colors.white,
                          ),
                        )
                      : Text(l10n.t('auth.registerCta')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
