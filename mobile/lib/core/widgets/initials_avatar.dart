import 'dart:async';

import 'package:flutter/material.dart';

import '../../app_scope.dart';
import '../media.dart';
import '../theme/app_theme.dart';

/// A circle with two letters: what the design uses wherever a photo is optional.
/// A doctor's face when the API sends one, their initials until then.
class PhotoAvatar extends StatefulWidget {
  const PhotoAvatar({
    required this.initials,
    this.photoUrl,
    this.size = 40,
    this.headers,
    this.onFailed,
    super.key,
  });

  final String initials;
  final String? photoUrl;
  final double size;

  /// What the request must carry: the account's own face is answered to the account
  /// that owns it, and an image widget sends nothing unless it is told to.
  final Map<String, String>? headers;

  /// Asked once when a picture does not load, so a dead address is replaced by a
  /// fresh one instead of leaving the letters up until the app is restarted.
  final Future<void> Function()? onFailed;

  @override
  State<PhotoAvatar> createState() => _PhotoAvatarState();
}

class _PhotoAvatarState extends State<PhotoAvatar> {
  bool _retried = false;

  Future<void> _retry(Future<void> Function()? onFailed) async {
    if (_retried || onFailed == null) {
      return;
    }
    _retried = true;
    await onFailed();
  }

  @override
  Widget build(BuildContext context) {
    // The API may answer with a path (patients/.../photo) or a whole address: the
    // one place that turns either into something the phone can load, so this face
    // cannot fail the way a doctor's or a service's picture does not.
    final url = mediaUrl(widget.photoUrl) ?? '';
    if (url.isEmpty) {
      return InitialsAvatar(initials: widget.initials, size: widget.size);
    }

    // A face the API answers to its owner is fetched with the owner's token: an image
    // widget sends no headers of its own, so without this the account's own picture is
    // the one picture the app cannot load.
    final scope = AppScope.maybeOf(context);
    final token = scope?.session.token;
    final headers = widget.headers ??
        (token == null || token.isEmpty
            ? null
            : <String, String>{'Authorization': 'Bearer $token'});
    final owned = url.contains('/auth/me/photo') || url.contains('/photo?');
    final onFailed = widget.onFailed ?? (owned ? scope?.session.refreshProfile : null);
    return ClipOval(
      child: Stack(
        alignment: Alignment.center,
        children: <Widget>[
          // The letters stay under the picture: the circle shows a face while
          // the file arrives instead of a hole, and keeps them if it never does.
          InitialsAvatar(initials: widget.initials, size: widget.size),
          Image.network(
            url,
            width: widget.size,
            height: widget.size,
            fit: BoxFit.cover,
            headers: headers,
            // A picture that will not load leaves the letters, never a hole - and asks
            // for a fresh address once, because the address is what usually died.
            errorBuilder: (_, __, ___) {
              unawaited(_retry(onFailed));

              return InitialsAvatar(initials: widget.initials, size: widget.size);
            },
            loadingBuilder: (
              BuildContext context,
              Widget child,
              ImageChunkEvent? progress,
            ) =>
                progress == null ? child : const SizedBox.shrink(),
          ),
        ],
      ),
    );
  }
}

class InitialsAvatar extends StatelessWidget {
  const InitialsAvatar({
    required this.initials,
    this.size = 40,
    this.background,
    this.foreground,
    this.icon,
    super.key,
  });

  final String initials;
  final double size;
  final Color? background;
  final Color? foreground;

  /// Drawn instead of the letters when there is no name to take letters from.
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: background ?? AppColors.primarySoft,
        shape: BoxShape.circle,
      ),
      child: icon != null
          ? Icon(icon, size: size * 0.55, color: foreground ?? AppColors.primary)
          : Text(
              initials,
              style: TextStyle(
                fontSize: size * 0.34,
                fontWeight: FontWeight.w600,
                color: foreground ?? AppColors.primary,
              ),
            ),
    );
  }
}
