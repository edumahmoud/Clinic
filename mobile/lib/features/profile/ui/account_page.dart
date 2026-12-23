import 'dart:ui' show lerpDouble;

import 'package:flutter/material.dart';

import '../../../app_scope.dart';
import '../../auth/data/session_controller.dart';
import '../../../core/config.dart';
import '../../../core/format.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/photo_picker.dart';
import '../../../core/widgets/initials_avatar.dart';
import '../../auth/models/user.dart';
import '../../auth/ui/phone_verify.dart';
import '../../appointments/ui/my_plan_page.dart';
// The medical file has its own PatientProfile; the account screen already
// imports the account one from the auth models, so this comes in named.
import '../../medical_file/data/patient_file_repository.dart' as medical;
import '../../medical_file/ui/patient_file_page.dart';
import 'notifications_page.dart';
import 'profile_edit_page.dart';

/// The patient's own details, the language switch, and the way out.
class AccountPage extends StatefulWidget {
  const AccountPage({super.key});

  @override
  State<AccountPage> createState() => _AccountPageState();
}

class _AccountPageState extends State<AccountPage> {
  final ScrollController _scroll = ScrollController();

  /// Whether this page can actually scroll far enough for the header to fold
  /// into its bar. The account page is short - a name, four rows, the language
  /// and the way out - so on most phones it ends before the face has travelled
  /// the whole way, and the patient is left looking at a face stuck halfway
  /// down the page. When there is not enough content to finish the move, the
  /// header simply stays as it is: a still picture beats one that never lands.
  bool _canCollapse = false;

  /// The health summary: the same four fields the medical file shows, read from
  /// the same repository, so a value recorded later appears here without a
  /// second entry. Null until it has been read.
  medical.PatientProfile? _health;
  bool _healthAsked = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadHealth());
  }

  Future<void> _loadHealth() async {
    if (_healthAsked || !mounted) {
      return;
    }
    _healthAsked = true;
    final scope = AppScope.of(context);
    final repository = medical.PatientFileRepository(
      appointments: scope.appointments,
      marketplace: scope.marketplace,
      locale: Localizations.localeOf(context).languageCode,
    );
    try {
      final medical.PatientProfile? profile = await repository.profile();
      if (mounted && profile != null) {
        setState(() => _health = profile);
      }
    } catch (_) {
      // A summary that will not load shows as not recorded; the medical file
      // itself still says what went wrong when it is opened.
    }
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  /// The page has to scroll at least as far as the header has to travel, or
  /// the face stops halfway and sits on top of the rows: the fold needs the
  /// full expanded height minus the bar it folds into.
  bool _measure(ScrollMetrics metrics) =>
      metrics.maxScrollExtent >=
      _AccountHeaderSliver.expandedHeight - kToolbarHeight + 8;

  @override
  Widget build(BuildContext context) {
    final scope = AppScope.of(context);
    // The page listens to the session, so a saved profile is on screen the
    // moment the answer arrives: the birth date, the age, the email. Going back
    // to the API for what the app has just been handed is what made the change
    // look late.
    return ListenableBuilder(
      listenable: scope.session,
      builder: (BuildContext context, Widget? _) => _page(context, scope),
    );
  }

  Widget _page(BuildContext context, AppScope scope) {
    final l10n = L10n.of(context);
    final user = scope.session.user;
    final patient = scope.session.profile?.patient;

    return Scaffold(
      body: SafeArea(
        // The status bar is the header sliver's own padding (`primary: true`).
        // Taking it here as well lifted the whole header by its height, which is
        // what cut the top of the face off on a tall phone.
        top: false,
        bottom: false,
        child: NotificationListener<ScrollMetricsNotification>(
          onNotification: (ScrollMetricsNotification notice) {
            final bool can = _measure(notice.metrics);
            if (can != _canCollapse) {
              // After the frame: the metrics arrive while this page is being
              // built, and a setState in the middle of that is a rebuild loop.
              WidgetsBinding.instance.addPostFrameCallback((_) {
                if (mounted) {
                  setState(() => _canCollapse = can);
                }
              });
            }
            return false;
          },
          child: CustomScrollView(
            controller: _scroll,
            slivers: <Widget>[
              // The face in the middle with the name under it and the pencil
              // beside it, shrinking into a pinned bar as the page scrolls: the
              // photo is the one thing here the patient changes about
              // themselves, so it leads and it stays. When the page is too short
              // to complete that move, the same header is drawn still.
              if (!_canCollapse)
                SliverToBoxAdapter(
                  child: _AccountHeaderStill(
                    name: user?.name ?? '',
                    photoUrl: user?.photoUrl ?? patient?.photoUrl,
                    title: l10n.t('account.title'),
                  ),
                ),
              if (_canCollapse)
                _AccountHeaderSliver(
                  name: user?.name ?? '',
                  photoUrl: user?.photoUrl ?? patient?.photoUrl,
                  title: l10n.t('account.title'),
                ),
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(
                  AppSpacing.lg,
                  0,
                  AppSpacing.lg,
                  AppSpacing.xxxl,
                ),
                sliver: SliverList(
                  delegate: SliverChildListDelegate(<Widget>[
                    const SizedBox(height: AppSpacing.xl),
                    // The page is four groups, in the order a patient reads
                    // them: who he is, what the clinic knows about his health,
                    // what he prefers, and the way out.
                    _SectionTitle(l10n.t('account.section.personal')),
                    const SizedBox(height: AppSpacing.md),
                    _InfoRow(
                      icon: Icons.mail_outline_rounded,
                      label: l10n.t('account.email'),
                      // An account without an email shows a dash: an empty string is
                      // not a value, and a blank row reads as a screen that failed.
                      value: <String?>[patient?.email, user?.email]
                          .map((String? value) => (value ?? '').trim())
                          .firstWhere(
                            (String value) => value.isNotEmpty,
                            orElse: () => '—',
                          ),
                    ),
                    _InfoRow(
                      icon: Icons.phone_outlined,
                      label: l10n.t('account.phone'),
                      // The number on the signed-in account, read from the answer the
                      // app just got for it. Nothing here is kept from an earlier
                      // account: signing out clears the lot.
                      value: user?.phone ?? patient?.phone ?? '—',
                      // The state rides on the number's own line: a small tick when it
                      // is confirmed, and the warning beside it when it is not.
                      trailing: _PhoneState(
                        verified: scope.session.phoneVerified,
                        onVerify: () => openPhoneVerification(context),
                      ),
                    ),
                    // The age, right under the number: the API's own number when it
                    // sends one, otherwise counted from the birth date the patient
                    // gave at registration.
                    if (patient?.age != null)
                      _InfoRow(
                        icon: Icons.cake_outlined,
                        label: l10n.t('account.age'),
                        value: l10n.t('account.years', <String, Object?>{
                          'count': patient!.age,
                        }),
                      ),
                    // The way to fix an unconfirmed number sits right under it, small
                    // and out of the way of the facts above.
                    if (scope.session.phoneVerified == false)
                      Align(
                        alignment: AlignmentDirectional.centerEnd,
                        child: TextButton(
                          onPressed: () => openPhoneVerification(context),
                          style: TextButton.styleFrom(
                            padding: const EdgeInsets.symmetric(horizontal: 8),
                            minimumSize: const Size(0, 34),
                            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                            textStyle: const TextStyle(
                              fontFamily: kFontFamily,
                              fontFamilyFallback: kFontFallback,
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                          child: Text(l10n.t('phone.verifyCta')),
                        ),
                      ),
                    // When the medical record carries a different number, saying so is
                    // better than showing one of the two and letting the other stand
                    // unexplained.
                    if ((patient?.phone ?? '').isNotEmpty &&
                        (user?.phone ?? '').isNotEmpty &&
                        patient!.phone != user!.phone)
                      _NoteRow(
                        icon: Icons.badge_outlined,
                        text: l10n.t('account.recordPhone', <String, Object?>{
                          'phone': patient.phone ?? '',
                        }),
                      ),
                    if (patient?.dateOfBirth != null)
                      _InfoRow(
                        icon: Icons.cake_outlined,
                        label: l10n.t('profile.dateOfBirth'),
                        last: true,
                        value: formatFullDate(
                          patient!.dateOfBirth!,
                          Localizations.localeOf(context).languageCode,
                        ),
                      )
                    else
                      const SizedBox.shrink(),
                    const SizedBox(height: AppSpacing.sm),
                    _ActionRow(
                      icon: Icons.edit_outlined,
                      label: l10n.t('profile.editTitle'),
                      onTap: () => Navigator.of(context).push(
                        MaterialPageRoute<void>(
                          builder: (_) => const ProfileEditPage(),
                        ),
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xl),
                    _HealthBlock(
                      profile: _health,
                      onOpen: () => Navigator.of(context).push(
                        MaterialPageRoute<void>(
                          builder: (_) => const PatientFilePage(),
                        ),
                      ),
                    ),
                    const SizedBox(height: AppSpacing.sm),
                    if (AppConfig.isSingleProvider) ...<Widget>[
                      _ActionRow(
                        icon: Icons.description_outlined,
                        label: l10n.t('account.medicalRecord'),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => const PatientFilePage(),
                          ),
                        ),
                      ),
                      const SizedBox(height: AppSpacing.sm),
                      _ActionRow(
                        icon: Icons.assignment_outlined,
                        label: l10n.t('account.myPlan'),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => const MyPlanPage(),
                          ),
                        ),
                      ),
                      const SizedBox(height: AppSpacing.sm),
                    ],
                    const SizedBox(height: AppSpacing.xl),
                    _SectionTitle(l10n.t('account.section.preferences')),
                    const SizedBox(height: AppSpacing.md),
                    Text(
                      l10n.t('account.language'),
                      style: const TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                        color: AppColors.muted,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    // Pills rather than a list: the choice is one tap either way, and
                    // it reads as one control instead of three rows. فصحى first, then
                    // العامية المصرية, then English; they wrap when the words do not fit
                    // one line.
                    _LanguagePills(
                      options: <MapEntry<String, String>>[
                        MapEntry<String, String>(
                          'ar',
                          l10n.t('account.pickFusha'),
                        ),
                        MapEntry<String, String>(
                          'ar-EG',
                          l10n.t('account.pickEgyptian'),
                        ),
                        MapEntry<String, String>(
                          'en',
                          l10n.t('account.pickEnglish'),
                        ),
                      ],
                    ),
                    const SizedBox(height: AppSpacing.xl),
                    const _NotificationsRow(),
                    const SizedBox(height: AppSpacing.xl),
                    _SectionTitle(l10n.t('account.section.account')),
                    const SizedBox(height: AppSpacing.md),
                    OutlinedButton(
                      onPressed: () => _confirmSignOut(context, l10n),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: AppColors.danger,
                        side: const BorderSide(color: AppColors.border),
                      ),
                      child: Text(l10n.t('auth.signOut')),
                    ),
                  ]),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _confirmSignOut(BuildContext context, L10n l10n) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (BuildContext dialogContext) => AlertDialog(
        title: Text(l10n.t('auth.signOutConfirm')),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text(l10n.t('common.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            style: TextButton.styleFrom(foregroundColor: AppColors.danger),
            child: Text(l10n.t('auth.signOut')),
          ),
        ],
      ),
    );
    if (confirmed == true && context.mounted) {
      await AppScope.of(context).session.signOut();
    }
  }
}

class _InfoRow extends StatelessWidget {
  const _InfoRow({
    required this.icon,
    required this.label,
    required this.value,
    this.trailing,
    this.last = false,
  });

  final IconData icon;
  final String label;
  final String value;

  /// What belongs to this row's fact: the state of the number, for instance.
  final Widget? trailing;
  final bool last;

  /// The three columns are fixed, so the phone row and the email row line up
  /// with each other instead of each finding its own width.
  static const double _iconColumn = 26;
  static const double _labelColumn = 96;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 48,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        border: last
            ? null
            : const Border(
                bottom: BorderSide(color: AppColors.surfaceAlt, width: 1),
              ),
      ),
      child: Row(
        children: <Widget>[
          SizedBox(
            width: _iconColumn,
            child: Icon(icon, size: 18, color: AppColors.muted),
          ),
          const SizedBox(width: AppSpacing.sm),
          SizedBox(
            width: _labelColumn,
            child: Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontSize: 13, color: AppColors.muted),
            ),
          ),
          const SizedBox(width: AppSpacing.sm),
          Expanded(
            child: Align(
              alignment: AlignmentDirectional.centerEnd,
              // A number and an address are Latin runs: left to right even on
              // an Arabic row, or the plus sign jumps to the end.
              child: Directionality(
                textDirection: TextDirection.ltr,
                child: Text(
                  value,
                  textAlign: TextAlign.end,
                  // A long address wraps rather than ending in an ellipsis.
                  maxLines: 2,
                  softWrap: true,
                  style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
            ),
          ),
          if (trailing != null) ...<Widget>[
            const SizedBox(width: AppSpacing.sm),
            trailing!,
          ],
        ],
      ),
    );
  }
}

class _ActionRow extends StatelessWidget {
  const _ActionRow({
    required this.icon,
    required this.label,
    required this.onTap,
    this.badge = 0,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  /// A number that is waiting behind this row, such as unread notifications.
  final int badge;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.card),
        child: Container(
          padding: const EdgeInsets.all(AppSpacing.lg),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.card),
            border: Border.all(color: AppColors.border),
          ),
          child: Row(
            children: <Widget>[
              Icon(icon, size: 18, color: AppColors.text),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                child: Text(
                  label,
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
              if (badge > 0) ...<Widget>[
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 8,
                    vertical: 2,
                  ),
                  decoration: BoxDecoration(
                    color: AppColors.primary,
                    borderRadius: BorderRadius.circular(AppRadius.pill),
                  ),
                  child: Text(
                    L10n.of(context).t('notifications.badge', <String, Object?>{
                      'value': '$badge',
                    }),
                    style: const TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w700,
                      color: Colors.white,
                    ),
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
              ],
              const Icon(Icons.chevron_right_rounded, color: AppColors.subtle),
            ],
          ),
        ),
      ),
    );
  }
}

/// The patient's picture: tap it to take one, choose one, or go back to the
/// letters. The circle never changes size, so the header never moves.
class _ProfilePhoto extends StatefulWidget {
  const _ProfilePhoto({required this.name, this.photoUrl, this.size = 56});

  final String name;
  final String? photoUrl;

  /// The circle's diameter. The header of the account page asks for a big one;
  /// anywhere else keeps the small default.
  final double size;

  @override
  State<_ProfilePhoto> createState() => _ProfilePhotoState();
}

enum _PhotoAction { gallery, camera, remove }

class _ProfilePhotoState extends State<_ProfilePhoto> {
  bool _busy = false;
  SessionController? _session;

  /// The circle listens to the session itself, so a new picture shows the
  /// moment the upload answers instead of on the next visit to this page.
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final SessionController session = AppScope.of(context).session;
    if (!identical(session, _session)) {
      _session?.removeListener(_onSession);
      _session = session..addListener(_onSession);
    }
  }

  void _onSession() {
    if (mounted) {
      setState(() {});
    }
  }

  @override
  void dispose() {
    _session?.removeListener(_onSession);
    super.dispose();
  }

  double get _badge {
    if (widget.size >= 80) {
      return 28;
    }
    if (widget.size <= 48) {
      return 16;
    }
    return 22;
  }

  Future<void> _tap() async {
    final l10n = L10n.of(context);
    final session = AppScope.of(context).session;
    final messenger = ScaffoldMessenger.of(context);
    final bool hasPhoto = ((_session?.user?.photoUrl ?? widget.photoUrl) ?? '')
        .trim()
        .isNotEmpty;

    final _PhotoAction? action = await showModalBottomSheet<_PhotoAction>(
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
                  l10n.t('profile.photoTitle'),
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w700,
                    color: AppColors.text,
                  ),
                ),
              ),
            ),
            _sheetTile(
              icon: Icons.photo_library_outlined,
              label: l10n.t('profile.photoGallery'),
              onTap: () => Navigator.of(sheetContext).pop(_PhotoAction.gallery),
            ),
            _sheetTile(
              icon: Icons.photo_camera_outlined,
              label: l10n.t('profile.photoCamera'),
              onTap: () => Navigator.of(sheetContext).pop(_PhotoAction.camera),
            ),
            if (hasPhoto)
              _sheetTile(
                icon: Icons.delete_outline_rounded,
                label: l10n.t('profile.removePhoto'),
                danger: true,
                onTap: () =>
                    Navigator.of(sheetContext).pop(_PhotoAction.remove),
              ),
            const SizedBox(height: AppSpacing.sm),
          ],
        ),
      ),
    );

    if (action == null || !mounted) {
      return;
    }

    if (action == _PhotoAction.remove) {
      setState(() => _busy = true);
      try {
        await session.removePhoto();
        messenger.showSnackBar(
          SnackBar(content: Text(l10n.t('profile.photoRemoved'))),
        );
      } catch (_) {
        messenger.showSnackBar(
          SnackBar(content: Text(l10n.t('profile.photoFailed'))),
        );
      } finally {
        if (mounted) {
          setState(() => _busy = false);
        }
      }
      return;
    }

    final PickedPhoto? picked = await PhotoPicker.instance.pick(
      action == _PhotoAction.camera ? PhotoSource.camera : PhotoSource.gallery,
    );
    if (picked == null || !mounted) {
      return;
    }
    if (!picked.fitsUpload) {
      messenger.showSnackBar(
        SnackBar(content: Text(l10n.t('profile.photoTooLarge'))),
      );
      return;
    }

    setState(() => _busy = true);
    try {
      await session.uploadPhoto(bytes: picked.bytes, filename: picked.filename);
      messenger.showSnackBar(
        SnackBar(content: Text(l10n.t('profile.photoSaved'))),
      );
    } catch (_) {
      messenger.showSnackBar(
        SnackBar(content: Text(l10n.t('profile.photoFailed'))),
      );
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Widget _sheetTile({
    required IconData icon,
    required String label,
    required VoidCallback onTap,
    bool danger = false,
  }) {
    return ListTile(
      leading: Icon(icon, color: danger ? AppColors.danger : AppColors.text),
      title: Text(
        label,
        style: TextStyle(
          fontSize: 14,
          color: danger ? AppColors.danger : AppColors.text,
        ),
      ),
      onTap: onTap,
    );
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final String? photo = _session?.user?.photoUrl ?? widget.photoUrl;
    return Semantics(
      button: true,
      label: l10n.t('profile.changePhoto'),
      child: GestureDetector(
        onTap: _busy ? null : _tap,
        child: Stack(
          clipBehavior: Clip.none,
          children: <Widget>[
            PhotoAvatar(
              initials: widget.name.isEmpty ? '?' : initialsOf(widget.name),
              photoUrl: photo,
              size: widget.size,
            ),
            PositionedDirectional(
              bottom: -2,
              end: -2,
              child: Container(
                // The badge keeps its share of the circle: a 28px camera on a
                // 40px face in the pinned bar swallowed the face.
                width: _badge,
                height: _badge,
                decoration: BoxDecoration(
                  color: AppColors.primary,
                  shape: BoxShape.circle,
                  border: Border.all(
                    color: Colors.white,
                    width: _badge >= 22 ? 2 : 1.4,
                  ),
                ),
                child: _busy
                    ? const Padding(
                        padding: EdgeInsets.all(4),
                        child: CircularProgressIndicator(
                          strokeWidth: 1.6,
                          color: Colors.white,
                        ),
                      )
                    : Icon(
                        Icons.photo_camera_rounded,
                        size: _badge >= 26 ? 14 : 9,
                        color: Colors.white,
                      ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The language choice as one segmented row: the chosen language is filled in
/// coral, the others sit behind an outline. It stays on one line when the words
/// fit and wraps when they do not, and it follows the page's direction.
/// The health summary: blood type and the three lists a dentist asks about.
///
/// A field with nothing recorded is shown as «غير مسجل» rather than hidden, so
/// the patient can see what is still missing. Tapping anywhere on it opens the
/// medical file, which is where the visits and the notes live.
class _HealthBlock extends StatelessWidget {
  const _HealthBlock({required this.profile, required this.onOpen});

  final medical.PatientProfile? profile;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final medical.PatientProfile? p = profile;
    final String nothing = l10n.t('health.notRecorded');

    String text(String? value) {
      final String trimmed = (value ?? '').trim();
      return trimmed.isEmpty ? nothing : trimmed;
    }

    String list(List<String> values) =>
        values.isEmpty ? nothing : values.join('، ');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Row(
          children: <Widget>[
            Expanded(
              child: Text(
                l10n.t('health.title'),
                style: const TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: AppColors.muted,
                ),
              ),
            ),
            TextButton(
              onPressed: onOpen,
              style: TextButton.styleFrom(
                padding: const EdgeInsets.symmetric(horizontal: 8),
                minimumSize: const Size(0, 30),
                tapTargetSize: MaterialTapTargetSize.shrinkWrap,
              ),
              child: Text(l10n.t('health.open')),
            ),
          ],
        ),
        const SizedBox(height: AppSpacing.sm),
        InkWell(
          onTap: onOpen,
          borderRadius: BorderRadius.circular(AppRadius.card),
          child: Container(
            padding: const EdgeInsets.symmetric(
              horizontal: AppSpacing.md,
              vertical: AppSpacing.sm,
            ),
            decoration: BoxDecoration(
              color: AppColors.background,
              borderRadius: BorderRadius.circular(AppRadius.card),
              border: Border.all(color: AppColors.border),
            ),
            child: Column(
              children: <Widget>[
                _InfoRow(
                  icon: Icons.bloodtype_outlined,
                  label: l10n.t('medicalFile.bloodType'),
                  value: text(p?.bloodType),
                ),
                _InfoRow(
                  icon: Icons.warning_amber_outlined,
                  label: l10n.t('medicalFile.allergies'),
                  value: list(p?.allergies ?? const <String>[]),
                ),
                _InfoRow(
                  icon: Icons.medication_outlined,
                  label: l10n.t('medicalFile.medications'),
                  value: list(p?.medications ?? const <String>[]),
                ),
                _InfoRow(
                  icon: Icons.favorite_border,
                  label: l10n.t('medicalFile.chronic'),
                  value: list(p?.chronicConditions ?? const <String>[]),
                  last: true,
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _LanguagePills extends StatelessWidget {
  const _LanguagePills({required this.options});

  /// The tag to set, and the word on the pill.
  final List<MapEntry<String, String>> options;

  @override
  Widget build(BuildContext context) {
    final controller = AppScope.of(context).locale;
    return Wrap(
      spacing: AppSpacing.sm,
      runSpacing: AppSpacing.sm,
      children: <Widget>[
        for (final MapEntry<String, String> option in options)
          _LanguagePill(
            label: option.value,
            selected: controller.tag == option.key,
            onTap: () => controller.setTag(option.key),
          ),
      ],
    );
  }
}

class _LanguagePill extends StatelessWidget {
  const _LanguagePill({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      selected: selected,
      child: Material(
        color: selected ? AppColors.primary : Colors.white,
        clipBehavior: Clip.antiAlias,
        shape: StadiumBorder(
          side: BorderSide(
            color: selected ? AppColors.primary : AppColors.border,
          ),
        ),
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(
              horizontal: AppSpacing.md,
              vertical: 9,
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                if (selected) ...<Widget>[
                  const Icon(
                    Icons.check_rounded,
                    size: 14,
                    color: Colors.white,
                  ),
                  const SizedBox(width: 4),
                ],
                Text(
                  label,
                  textAlign: TextAlign.center,
                  style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                    color: selected ? Colors.white : AppColors.text,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// The state of the number, beside the number itself: a small tick when the API
/// says it is confirmed, and the warning with the way to fix it when it is not.
///
/// The state is the API's answer when it sends one; when it sends none the line
/// stays quiet rather than claiming either way, and the booking screen says the
/// truth the moment the API refuses.
class _PhoneState extends StatelessWidget {
  const _PhoneState({required this.verified, required this.onVerify});

  final bool? verified;
  final Future<bool> Function() onVerify;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    final bool? state = verified;
    if (state == null) {
      return const SizedBox.shrink();
    }
    if (state) {
      return Semantics(
        label: l10n.t('phone.statusVerified'),
        child: const Icon(
          Icons.check_circle_rounded,
          size: 16,
          color: AppColors.teal,
        ),
      );
    }
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        const Icon(
          Icons.error_outline_rounded,
          size: 15,
          color: AppColors.caution,
        ),
        const SizedBox(width: 3),
        Text(
          l10n.t('phone.statusUnverified'),
          style: const TextStyle(
            fontSize: 11.5,
            fontWeight: FontWeight.w600,
            color: AppColors.caution,
          ),
        ),
      ],
    );
  }
}

/// A quiet line under a row: a fact that belongs to the row above it.
class _NoteRow extends StatelessWidget {
  const _NoteRow({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsetsDirectional.only(
        start: 26 + AppSpacing.sm,
        bottom: AppSpacing.sm,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Icon(icon, size: 14, color: AppColors.subtle),
          const SizedBox(width: AppSpacing.xs),
          Expanded(
            child: Text(
              text,
              style: const TextStyle(fontSize: 11.5, color: AppColors.muted),
            ),
          ),
        ],
      ),
    );
  }
}

/// The way into the inbox, with the number waiting on it.
///
/// The count is read from the API rather than kept from an earlier visit: a
/// reminder that arrived an hour ago is waiting on this row.
class _NotificationsRow extends StatefulWidget {
  const _NotificationsRow();

  @override
  State<_NotificationsRow> createState() => _NotificationsRowState();
}

class _NotificationsRowState extends State<_NotificationsRow> {
  int _unread = 0;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _refresh();
  }

  Future<void> _refresh() async {
    try {
      final int count = await AppScope.of(context).notifications.unreadCount();
      if (mounted) {
        setState(() => _unread = count);
      }
    } catch (_) {
      // The inbox itself will say what went wrong; the row stays quiet.
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.of(context);
    return _ActionRow(
      icon: Icons.notifications_none_rounded,
      label: l10n.t('notifications.title'),
      badge: _unread,
      onTap: () async {
        await Navigator.of(context).push(
          MaterialPageRoute<void>(builder: (_) => const NotificationsPage()),
        );
        await _refresh();
      },
    );
  }
}

/// The account's header: the face, the name under it and the pencil beside it.
///
/// Pinned, and shrinking as the page scrolls: the face comes down from 96 to
/// 40 and moves to the leading edge, the name follows it, and the page's title
/// steps out once the bar has taken over.
/// The same header, drawn still.
///
/// Used when the page has no more content than it shows: the face, the name and
/// the pencil are laid out exactly as the collapsing header lays them out at
/// rest, and nothing moves, because there is nowhere for the move to finish.
class _AccountHeaderStill extends StatelessWidget {
  const _AccountHeaderStill({
    required this.name,
    required this.photoUrl,
    required this.title,
  });

  final String name;
  final String? photoUrl;
  final String title;

  @override
  Widget build(BuildContext context) {
    // The same box the sliver occupies at rest: its expanded height plus the
    // status bar, which the body itself already steps down by. Padding it here
    // as well would push the face down twice on a phone with a notch.
    return SizedBox(
      height:
          _AccountHeaderSliver.expandedHeight +
          MediaQuery.paddingOf(context).top,
      child: _AccountHeaderBody(
        name: name,
        photoUrl: photoUrl,
        title: title,
        t: 0,
      ),
    );
  }
}

class _AccountHeaderSliver extends StatelessWidget {
  const _AccountHeaderSliver({
    required this.name,
    required this.photoUrl,
    required this.title,
  });

  final String name;
  final String? photoUrl;
  final String title;

  static const double expandedHeight = 196;

  static const double _faceBig = 96;
  static const double _faceSmall = 40;

  @override
  Widget build(BuildContext context) {
    return SliverAppBar(
      pinned: true,
      primary: true,
      expandedHeight: expandedHeight,
      backgroundColor: AppColors.background,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      scrolledUnderElevation: 0,
      automaticallyImplyLeading: false,
      flexibleSpace: LayoutBuilder(
        builder: (BuildContext context, BoxConstraints constraints) {
          final double rest =
              expandedHeight + MediaQuery.paddingOf(context).top;
          final double shrunk =
              MediaQuery.paddingOf(context).top + kToolbarHeight;
          final double span = rest - shrunk;
          final double t = span <= 0
              ? 1
              : ((rest - constraints.maxHeight) / span).clamp(0.0, 1.0);
          return _AccountHeaderBody(
            name: name,
            photoUrl: photoUrl,
            title: title,
                t: t,
          );
        },
      ),
    );
  }
}

/// The header's own layout, for both the sliver and the still version.
///
/// [t] is how far the page has folded into its bar: 0 is the face large and
/// centred with the name under it, 1 is the face in the bar with the name
/// beside it. One widget draws both ends and everything between, so the two
/// versions can never drift apart.
class _AccountHeaderBody extends StatelessWidget {
  const _AccountHeaderBody({
    required this.name,
    required this.photoUrl,
    required this.title,
    required this.t,
  });

  final String name;
  final String? photoUrl;
  final String title;
  final double t;

  @override
  Widget build(BuildContext context) {
    final bool rtl = Directionality.of(context) == TextDirection.rtl;
    final double status = MediaQuery.paddingOf(context).top;

    return LayoutBuilder(
      builder: (BuildContext context, BoxConstraints constraints) {
        final double width = constraints.maxWidth;
        final double face = lerpDouble(
          _AccountHeaderSliver._faceBig,
          _AccountHeaderSliver._faceSmall,
          t,
        )!;
        final double faceLead = lerpDouble(
          width / 2 - _AccountHeaderSliver._faceBig / 2,
          AppSpacing.lg,
          t,
        )!;
        final double faceTop = lerpDouble(
          status + 46,
          status + (kToolbarHeight - _AccountHeaderSliver._faceSmall) / 2,
          t,
        )!;
        final double nameSize = lerpDouble(18, 15.5, t)!;
        final double nameTop = lerpDouble(
          status + 46 + _AccountHeaderSliver._faceBig + AppSpacing.md,
          status + (kToolbarHeight - 30) / 2,
          t,
        )!;
        final double nameLead = lerpDouble(
          0,
          AppSpacing.lg + _AccountHeaderSliver._faceSmall + AppSpacing.sm,
          t,
        )!;
        final double nameWidth = lerpDouble(
          width,
          width -
              (AppSpacing.lg +
                  _AccountHeaderSliver._faceSmall +
                  AppSpacing.sm) -
              AppSpacing.lg,
          t,
        )!;
        final double titleFade = (1 - t * 2.4).clamp(0.0, 1.0);

        return Stack(
          children: <Widget>[
            if (titleFade > 0.01)
              PositionedDirectional(
                start: AppSpacing.lg,
                top: status + AppSpacing.md,
                child: Opacity(
                  opacity: titleFade,
                  child: Text(
                    title,
                    style: Theme.of(context).textTheme.headlineSmall,
                  ),
                ),
              ),
            Positioned(
              left: rtl ? width - faceLead - face : faceLead,
              top: faceTop,
              width: face,
              height: face,
              child: _ProfilePhoto(name: name, photoUrl: photoUrl, size: face),
            ),
            Positioned(
              left: rtl ? width - nameLead - nameWidth : nameLead,
              top: nameTop,
              width: nameWidth,
              height: 30,
              child: Align(
                alignment: Alignment.lerp(
                  Alignment.center,
                  AlignmentDirectional.centerStart.resolve(
                    Directionality.of(context),
                  ),
                  t,
                )!,
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: <Widget>[
                    Flexible(
                      child: Text(
                        name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontSize: nameSize,
                          fontWeight: FontWeight.w700,
                          color: AppColors.text,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        );
      },
    );
  }
}

/// A group's name over its rows: the same weight and colour the rest of the app
/// gives a section, so the page reads as groups of the same kind of thing
/// rather than one long list.
class _SectionTitle extends StatelessWidget {
  const _SectionTitle(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Text(
      text,
      style: const TextStyle(
        fontSize: 14,
        fontWeight: FontWeight.w600,
        color: AppColors.text,
      ),
    );
  }
}
