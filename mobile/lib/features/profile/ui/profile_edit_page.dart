import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../../core/errors.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_field.dart';

/// Editing the patient's own record: the name, the sign-in phone, the birth date
/// and the email. The phone is the login handle, so the page says so before it is
/// changed.
class ProfileEditPage extends StatefulWidget {
  const ProfileEditPage({super.key});

  @override
  State<ProfileEditPage> createState() => _ProfileEditPageState();
}

class _ProfileEditPageState extends State<ProfileEditPage> {
  final _formKey = GlobalKey<FormState>();
  final TextEditingController _name = TextEditingController();
  final TextEditingController _phone = TextEditingController();
  final TextEditingController _email = TextEditingController();
  DateTime? _dateOfBirth;
  bool _filled = false;
  bool _busy = false;
  String? _error;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_filled) {
      return;
    }
    _filled = true;
    final profile = AppScope.of(context).session.profile;
    _name.text = profile?.patient.displayName ?? '';
    _phone.text = profile?.patient.phone ?? '';
    _email.text = profile?.patient.email ?? '';
    _dateOfBirth = profile?.patient.dateOfBirth;
  }

  @override
  void dispose() {
    _name.dispose();
    _phone.dispose();
    _email.dispose();
    super.dispose();
  }

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: _dateOfBirth ?? DateTime(now.year - 25, now.month, now.day),
      firstDate: DateTime(1900),
      lastDate: now.subtract(const Duration(days: 1)),
    );
    if (picked != null) {
      setState(() => _dateOfBirth = picked);
    }
  }

  Future<void> _save() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      // The number goes only when it really changed: sending the same one
      // starts a proof of a new number instead of saving the rest of the form.
      final String typed = _phone.text.trim();
      final String current = (AppScope.of(context).session.user?.phone ?? '')
          .trim();
      String digits(String value) =>
          value.replaceAll(RegExp(r'[^0-9+]'), '');
      final bool phoneChanged =
          typed.isNotEmpty && digits(typed) != digits(current);
      await AppScope.of(context).session.updateProfile(
        displayName: _name.text.trim(),
        phone: phoneChanged ? typed : null,
        email: _email.text.trim(),
        dateOfBirth: _dateOfBirth,
      );
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(L10n.of(context).t('profile.saved'))),
      );
      Navigator.of(context).pop(true);
    } catch (error) {
      if (!mounted) {
        return;
      }
      // Every failure ends here with a sentence: a refused field, a dead
      // network, or an answer the app could not read. The button never keeps
      // turning on a save that is already over.
      setState(() {
        _error = error is ApiException
            ? (error.fieldErrors.isNotEmpty
                  ? error.fieldErrors.values.first.first
                  : describeFailure(context, error))
            : L10n.of(context).t('common.genericError');
      });
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('profile.editTitle'))),
      body: SafeArea(
        child: Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            children: <Widget>[
              AppField(
                label: l10n.t('profile.name'),
                controller: _name,
                textInputAction: TextInputAction.next,
                autofillHints: const <String>[AutofillHints.name],
                validator: (value) => (value == null || value.trim().length < 2)
                    ? l10n.t('common.required')
                    : null,
              ),
              const SizedBox(height: AppSpacing.lg),
              AppField(
                label: l10n.t('profile.phone'),
                controller: _phone,
                textDirection: TextDirection.ltr,
                keyboardType: TextInputType.phone,
                textInputAction: TextInputAction.next,
                autofillHints: const <String>[AutofillHints.telephoneNumber],
              ),
              const SizedBox(height: AppSpacing.xs),
              Text(
                l10n.t('profile.phoneNote'),
                style: const TextStyle(fontSize: 11, color: AppColors.muted),
              ),
              const SizedBox(height: AppSpacing.lg),
              AppField(
                label: l10n.t('profile.email'),
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                textInputAction: TextInputAction.done,
                autofillHints: const <String>[AutofillHints.email],
              ),
              const SizedBox(height: AppSpacing.lg),
              Text(
                l10n.t('profile.dateOfBirth'),
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w500,
                  color: AppColors.muted,
                ),
              ),
              const SizedBox(height: AppSpacing.sm),
              OutlinedButton(
                onPressed: _pickDate,
                style: OutlinedButton.styleFrom(
                  foregroundColor: AppColors.text,
                  alignment: AlignmentDirectional.centerStart,
                ),
                child: Text(
                  _dateOfBirth == null
                      ? l10n.t('profile.add')
                      : '${_dateOfBirth!.year}-${_dateOfBirth!.month.toString().padLeft(2, '0')}-${_dateOfBirth!.day.toString().padLeft(2, '0')}',
                ),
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
                onPressed: _busy ? null : _save,
                child: _busy
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: Colors.white,
                        ),
                      )
                    : Text(l10n.t('profile.save')),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
