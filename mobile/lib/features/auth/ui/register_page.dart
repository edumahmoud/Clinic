import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/errors.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/phone.dart';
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
  Map<String, String> _fieldErrors = const <String, String>{};
  bool _obscure = true;
  final GlobalKey _errorKey = GlobalKey();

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
    setState(() {
      _error = null;
      _fieldErrors = const <String, String>{};
    });
    final scope = AppScope.of(context);
    final name = _name.text.trim();
    // The API only speaks E.164, and the field lets people type the number the
    // way they say it. One conversion here, so what is sent is unambiguous.
    final phone = toE164(_phone.text);
    final password = _password.text;
    if (phone == null) {
      setState(() => _error = L10n.of(context).t('auth.phoneInvalid'));
      return;
    }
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
            resendAfterSeconds: challenge.resendAfterSeconds,
            devCode: challenge.demoCode,
            codeLength: challenge.codeLength,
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
      // A field the server complained about gets its sentence under that
      // field; everything else (429, a slow server) gets the banner.
      final sentence = describeFailure(context, error);
      setState(() {
        _fieldErrors = <String, String>{
          for (final MapEntry<String, List<String>> entry
              in error.fieldErrors.entries)
            entry.key: entry.value.first,
        };
        // The registration refusals arrive with a reason instead of a field
        // map; they still belong under the field they are about.
        if (_fieldErrors.isEmpty) {
          final reason = error.reason ?? '';
          if (reason.startsWith('phone')) {
            _fieldErrors = <String, String>{'phone': sentence};
          } else if (reason.startsWith('name')) {
            _fieldErrors = <String, String>{'name': sentence};
          }
        }
        _error = _fieldErrors.isEmpty ? sentence : null;
      });

      // The line sits under the form; without this a keyboard can hide it and
      // the screen just looks stuck.
      final errorContext = _errorKey.currentContext;
      if (errorContext != null) {
        await Scrollable.ensureVisible(
          errorContext,
          alignment: 0.5,
          duration: const Duration(milliseconds: 200),
        );
      }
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
          padding: EdgeInsets.fromLTRB(
            AppSpacing.xl,
            AppSpacing.xl,
            AppSpacing.xl,
            // Leave room for the keyboard so the last field and the button are
            // never cut in half while somebody types.
            AppSpacing.xl + MediaQuery.viewInsetsOf(context).bottom,
          ),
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
                  errorText: _fieldErrors['name'],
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
                  errorText: _fieldErrors['phone'],
                  hint: l10n.t('auth.phoneHint'),
                  prefixText: '+20 ',
                  textDirection: TextDirection.ltr,
                  keyboardType: TextInputType.phone,
                  textInputAction: TextInputAction.next,
                  scrollPadding: const EdgeInsets.only(bottom: 120),
                  inputFormatters: const <TextInputFormatter>[TrunkZeroFormatter()],
                  autofillHints: const <String>[AutofillHints.telephoneNumber],
                  validator: (value) {
                    if ((value ?? '').trim().isEmpty) {
                      return l10n.t('common.required');
                    }
                    if (!isPhoneNumber(value!)) {
                      return l10n.t('auth.phoneInvalid');
                    }
                    return null;
                  },
                ),
                const SizedBox(height: AppSpacing.lg),
                AppField(
                  label: l10n.t('auth.password'),
                  controller: _password,
                  errorText: _fieldErrors['password'],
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
                  // Always masked: the eye on the first field reveals what that
                  // field holds, and there is no reason to unmask this one.
                  obscure: true,
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  scrollPadding: const EdgeInsets.only(bottom: 160),
                  autofillHints: const <String>[AutofillHints.newPassword],
                  validator: (value) => value != _password.text
                      ? l10n.t('auth.passwordMismatch')
                      : null,
                ),
                if (_error != null) ...<Widget>[
                  const SizedBox(height: AppSpacing.md),
                  Text(
                    _error!,
                    key: _errorKey,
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
