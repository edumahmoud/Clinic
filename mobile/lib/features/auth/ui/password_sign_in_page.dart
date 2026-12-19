import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/errors.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/phone.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_field.dart';

/// The door a patient opens with the number and the password they chose when
/// they registered. It is the one door that works without an SMS provider.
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

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('auth.usePassword'))),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(AppSpacing.xl),
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: <Widget>[
                AppField(
                  label: l10n.t('auth.phone'),
                  controller: _phone,
                  hint: l10n.t('auth.phoneHint'),
                  prefixText: '+20 ',
                  textDirection: TextDirection.ltr,
                  keyboardType: TextInputType.phone,
                  textInputAction: TextInputAction.next,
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
                  validator: (value) =>
                      (value == null || value.isEmpty) ? l10n.t('common.required') : null,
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
                      : Text(l10n.t('auth.signInCta')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
