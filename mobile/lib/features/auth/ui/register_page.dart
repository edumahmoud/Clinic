import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../app_scope.dart';
import '../../../core/errors.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/phone.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import 'auth_frame.dart';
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

  /// The patient's birth date: the centre needs it, and the app asks for it
  /// once, here, so the record is right from the first day.
  DateTime? _birthDate;
  String? _birthDateError;
  final GlobalKey _errorKey = GlobalKey();

  @override
  void dispose() {
    _name.dispose();
    _phone.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  /// The birth date, picked on the platform's own calendar.
  Future<void> _pickBirthDate() async {
    final DateTime now = DateTime.now();
    final DateTime? picked = await showDatePicker(
      context: context,
      // A birthday picker that opens on «today, twenty-five years ago» moves
      // with the clock, so the same screen shows a different date every day.
      // It opens on a fixed day of that year instead.
      initialDate: _birthDate ?? DateTime(now.year - 25, 1, 1),
      firstDate: DateTime(now.year - 120),
      lastDate: now,
      helpText: L10n.of(context).t('auth.birthDate'),
    );
    if (picked == null || !mounted) {
      return;
    }
    setState(() {
      _birthDate = picked;
      _birthDateError = null;
    });
  }

  Future<void> _submit() async {
    final bool formOk = _formKey.currentState?.validate() ?? false;
    if (_birthDate == null) {
      setState(() => _birthDateError = L10n.of(context).t('common.required'));
    }
    if (!formOk || _birthDate == null) {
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
        birthdate: _birthDate!,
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
              birthdate: _birthDate!,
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
      // A field this screen draws gets its sentence under it. Anything else —
      // a field the API added and this screen does not have yet, a 429, a
      // server error — has to be said out loud in the banner: a tap that
      // answers with nothing is a button that looks broken.
      setState(() {
        _fieldErrors = <String, String>{
          for (final MapEntry<String, List<String>> entry
              in error.fieldErrors.entries)
            if (entry.value.isNotEmpty)
              if (_sentenceFor(L10n.of(context), entry.key) case final String s)
                entry.key: s,
        };
        // The registration refusals arrive with a reason instead of a field
        // map; they still belong under the field they are about.
        if (_fieldErrors.isEmpty && error.fieldErrors.isEmpty) {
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

    return AuthScaffold(
      title: l10n.t('auth.registerTitle'),
      subtitle: l10n.t('auth.registerSubtitle'),
      // Five fields, their labels and the air the button needs are taller than
      // the other forms, so the coral gives up more height here and the page
      // still ends on the phone without squeezing anything.
      headerRatio: 0.24,
      children: <Widget>[
        Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              AuthField(
                label: l10n.t('auth.fullName'),
                icon: Icons.person_outline_rounded,
                controller: _name,
                errorText: _fieldErrors['name'],
                textInputAction: TextInputAction.next,
                autofillHints: const <String>[AutofillHints.name],
                validator: (value) => (value == null || value.trim().length < 2)
                    ? l10n.t('common.required')
                    : null,
              ),
              const SizedBox(height: AppSpacing.sm),
              AuthField(
                label: l10n.t('auth.phone'),
                icon: Icons.smartphone_rounded,
                controller: _phone,
                errorText: _fieldErrors['phone'],
                hint: kPhoneHint,
                textDirection: TextDirection.ltr,
                keyboardType: TextInputType.phone,
                textInputAction: TextInputAction.next,
                scrollPadding: const EdgeInsets.only(bottom: 120),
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
              const SizedBox(height: AppSpacing.sm),
              AuthField(
                label: l10n.t('auth.password'),
                icon: Icons.lock_outline_rounded,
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
              const SizedBox(height: AppSpacing.sm),
              AuthField(
                label: l10n.t('auth.confirmPassword'),
                icon: Icons.lock_reset_rounded,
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
              const SizedBox(height: AppSpacing.sm),
              _BirthDateField(
                label: l10n.t('auth.birthDate'),
                hint: l10n.t('auth.pickBirthDate'),
                date: _birthDate,
                errorText: _birthDateError ?? _fieldErrors['birthdate'],
                onTap: _pickBirthDate,
              ),
              if (_error != null) ...<Widget>[
                const SizedBox(height: AppSpacing.md),
                AuthInlineError(key: _errorKey, message: _error!),
              ],
            ],
          ),
        ),
        AuthPillButton(
          label: l10n.t('auth.registerCta'),
          busy: session.busy,
          onPressed: _submit,
        ),
      ],
      footerSpace: 36,
      footer: AuthFooter(
        prompt: l10n.t('auth.haveAccount'),
        action: l10n.t('auth.signIn'),
        onTap: () => Navigator.of(context).maybePop(),
      ),
    );
  }
}

/// The birth date, in the shape of the fields above it: a label, a bordered
/// row, and the platform's calendar behind a tap.
class _BirthDateField extends StatelessWidget {
  const _BirthDateField({
    required this.label,
    required this.hint,
    required this.date,
    required this.errorText,
    required this.onTap,
  });

  final String label;
  final String hint;
  final DateTime? date;
  final String? errorText;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final String? chosen = date == null
        ? null
        : '${date!.year}-${date!.month.toString().padLeft(2, '0')}-${date!.day.toString().padLeft(2, '0')}';
    final bool bad = (errorText ?? '').isNotEmpty;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Text(
          label,
          style: const TextStyle(
            fontSize: 12.5,
            fontWeight: FontWeight.w600,
            color: AppColors.muted,
          ),
        ),
        const SizedBox(height: 2),
        InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(AppRadius.field),
          child: Container(
            height: 48,
            padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md),
            decoration: BoxDecoration(
              color: AppColors.background,
              borderRadius: BorderRadius.circular(AppRadius.field),
              border: Border.all(
                color: bad ? AppColors.danger : AppColors.border,
              ),
            ),
            child: Row(
              children: <Widget>[
                Icon(
                  Icons.cake_outlined,
                  size: 18,
                  color: bad ? AppColors.danger : AppColors.muted,
                ),
                const SizedBox(width: AppSpacing.sm),
                Expanded(
                  child: Directionality(
                    textDirection: TextDirection.ltr,
                    child: Text(
                      chosen ?? hint,
                      style: TextStyle(
                        fontSize: 14,
                        color: chosen == null
                            ? AppColors.subtle
                            : AppColors.text,
                      ),
                    ),
                  ),
                ),
                const Icon(
                  Icons.calendar_month_outlined,
                  size: 18,
                  color: AppColors.subtle,
                ),
              ],
            ),
          ),
        ),
        if (bad) ...<Widget>[
          const SizedBox(height: 4),
          Text(
            errorText!,
            style: const TextStyle(fontSize: 11.5, color: AppColors.danger),
          ),
        ],
      ],
    );
  }
}

/// What to say under a field the API refused. The server's own sentences are
/// English, and an English sentence never goes on this screen: each field the
/// form draws has a line in the patient's language that states the rule the
/// server is enforcing.
String? _sentenceFor(L10n l10n, String field) => switch (field) {
  'name' => l10n.t('auth.nameRule'),
  'phone' => l10n.t('auth.phoneInvalid'),
  'password' => l10n.t('auth.passwordRule'),
  'birthdate' => l10n.t('auth.birthDateRequired'),
  _ => null,
};
