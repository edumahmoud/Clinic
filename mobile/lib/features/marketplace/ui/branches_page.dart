import 'dart:io' show Platform;

import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/links.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../marketplace/data/marketplace_repository.dart';
import '../../marketplace/models/marketplace.dart';
import '../../marketplace/ui/branch_page.dart';

/// One branch, as the offerings describe it: a name, where it is, and the pin
/// the centre placed on it in the console.
class _Pin {
  const _Pin({
    required this.name,
    this.address,
    this.phone,
    this.week,
    this.point,
  });

  final String name;
  final String? address;
  final String? phone;
  final Map<String, String>? week;

  /// Null until the centre sets the branch's coordinates; a branch with no pin
  /// is still a branch, and is listed under the map rather than drawn on it.
  final LatLng? point;
}

/// True inside `flutter test`, where there is no network to fetch a tile from.
final bool _underTest = Platform.environment['FLUTTER_TEST'] == 'true';

/// Where the centre works: its branches on a map.
///
/// The pins come from the offerings the app already has - each one carries its
/// branch with the address, the phone and the week - so the screen needs no
/// route of its own and no key: OpenStreetMap tiles, the app's own name on the
/// requests, and the credit line the tiles require.
class BranchesPage extends StatefulWidget {
  const BranchesPage({this.providerId, super.key});

  /// A one-centre build carries its own id; the marketplace build passes one.
  final String? providerId;

  @override
  State<BranchesPage> createState() => _BranchesPageState();
}

class _BranchesPageState extends State<BranchesPage> {
  bool _loading = true;
  Object? _error;
  List<_Pin> _pins = const <_Pin>[];
  int _chosen = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    if (!mounted) {
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    final String id = (widget.providerId ?? AppConfig.centerProviderId).trim();
    try {
      final Cached<ClinicCatalogue> answer =
          await AppScope.of(context).marketplace.catalogue(id);
      if (!mounted) {
        return;
      }
      setState(() {
        _pins = _pinsOf(answer.value);
        _loading = false;
        _chosen = _pins.indexWhere((_Pin pin) => pin.point != null);
        if (_chosen < 0) {
          _chosen = 0;
        }
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _error = error;
        _loading = false;
      });
    }
  }

  /// The offerings grouped by branch, the same way the home page groups them:
  /// the branch name is the key, and the first offering that carries a pin
  /// gives the branch its place on the map.
  static List<_Pin> _pinsOf(ClinicCatalogue catalogue) {
    final Map<String, _Pin> byName = <String, _Pin>{};
    for (final Offering offering in catalogue.offerings) {
      final String name = (offering.branchName ?? '').trim();
      if (name.isEmpty) {
        continue;
      }
      final double? lat = offering.branchLat;
      final double? lng = offering.branchLng;
      final _Pin? known = byName[name];
      byName[name] = _Pin(
        name: name,
        address: (offering.branchAddress ?? '').trim().isEmpty
            ? known?.address
            : offering.branchAddress!.trim(),
        phone: (offering.branchPhone ?? '').trim().isEmpty
            ? known?.phone
            : offering.branchPhone!.trim(),
        week: known?.week ?? offering.branchHours,
        point: known?.point ??
            (lat == null || lng == null ? null : LatLng(lat, lng)),
      );
    }
    return byName.values.toList(growable: false);
  }

  /// The phone's own maps app, and the web map when there is none: the
  /// coordinates travel in the link, so neither needs a key or an account.
  Future<void> _openDirections(_Pin pin) async {
    final LatLng? point = pin.point;
    if (point == null) {
      return;
    }
    final String coordinates = '${point.latitude},${point.longitude}';
    final bool handed = await openExternal(
      'geo:$coordinates?q=$coordinates(${Uri.encodeComponent(pin.name)})',
    );
    if (handed) {
      return;
    }
    await openExternal(
      'https://www.google.com/maps/dir/?api=1&destination=$coordinates',
    );
  }

  void _openBranch(_Pin pin) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => BranchPage(
          providerName: AppConfig.brandName,
          name: pin.name,
          address: pin.address,
          phone: pin.phone,
          week: pin.week,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final L10n l10n = L10n.of(context);
    final List<_Pin> placed = _pins
        .where((_Pin pin) => pin.point != null)
        .toList(growable: false);

    return Scaffold(
      appBar: AppBar(title: Text(l10n.t('branches.title'))),
      body: SafeArea(
        top: false,
        child: _loading
            ? const LoadingView()
            : _error != null
                ? ErrorView(error: _error!, onRetry: _load)
                : _pins.isEmpty
                    ? EmptyView(
                        icon: Icons.place_outlined,
                        title: l10n.t('branches.empty'),
                        body: l10n.t('branches.emptyBody'),
                      )
                    : Stack(
                        children: <Widget>[
                          _map(l10n, placed),
                          if (placed.isEmpty)
                            Positioned(
                              top: AppSpacing.md,
                              left: AppSpacing.lg,
                              right: AppSpacing.lg,
                              child: _note(l10n.t('branches.noPin')),
                            ),
                          Positioned(
                            left: AppSpacing.lg,
                            right: AppSpacing.lg,
                            bottom: AppSpacing.lg,
                            child: _card(l10n, placed.isEmpty ? _pins : placed),
                          ),
                        ],
                      ),
      ),
    );
  }

  Widget _map(L10n l10n, List<_Pin> placed) {
    final _Pin? chosen = _selected(placed);
    // With no pin anywhere the map opens on Cairo and the note above the card
    // says why nothing is drawn on it.
    final LatLng centre = chosen?.point ??
        (placed.isEmpty ? const LatLng(30.0444, 31.2357) : placed.first.point!);
    return FlutterMap(
      options: MapOptions(
        initialCenter: centre,
        initialZoom: placed.isEmpty ? 6 : 14,
        // A sideways drag belongs to the shell, which turns the tab: the map
        // answers a pinch and a double tap, and leaves the swipe to the bar.
        interactionOptions: const InteractionOptions(
          flags: InteractiveFlag.pinchZoom | InteractiveFlag.doubleTapZoom,
        ),
        onTap: (_, __) {},
      ),
      children: <Widget>[
        // The tiles are fetched over the network, and a widget test has no
        // network: under `flutter test` the map lays out and draws its pins
        // without asking for a single tile.
        if (!_underTest)
          TileLayer(
            // OpenStreetMap's own tiles. No key, no account, and the app's name
            // on the request, which their policy asks for.
            urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            userAgentPackageName: 'com.clinicflow.itqan',
            maxNativeZoom: 19,
          ),
        if (placed.isNotEmpty)
          MarkerLayer(
            markers: <Marker>[
              for (final _Pin pin in placed)
                Marker(
                  point: pin.point!,
                  width: 44,
                  height: 44,
                  child: GestureDetector(
                    onTap: () => setState(
                      () => _chosen = placed.indexOf(pin),
                    ),
                    child: Icon(
                      Icons.location_on_rounded,
                      size: 40,
                      color: identical(pin, chosen)
                          ? AppColors.primary
                          : AppColors.coral,
                    ),
                  ),
                ),
            ],
          ),
        // The credit line the tiles require, always on screen.
        RichAttributionWidget(
          attributions: <SourceAttribution>[
            TextSourceAttribution('OpenStreetMap contributors'),
          ],
        ),
      ],
    );
  }

  _Pin? _selected(List<_Pin> placed) {
    if (placed.isEmpty) {
      return null;
    }
    if (_chosen < 0 || _chosen >= placed.length) {
      return placed.first;
    }
    return placed[_chosen];
  }

  Widget _note(String text) => Container(
        padding: const EdgeInsets.symmetric(
          horizontal: AppSpacing.md,
          vertical: AppSpacing.sm,
        ),
        decoration: BoxDecoration(
          color: AppColors.background,
          borderRadius: BorderRadius.circular(AppRadius.card),
          border: Border.all(color: AppColors.border),
        ),
        child: Text(
          text,
          style: const TextStyle(fontSize: 12, color: AppColors.muted),
        ),
      );

  Widget _card(L10n l10n, List<_Pin> shown) {
    final _Pin? pin = _selected(shown);
    if (pin == null) {
      return const SizedBox.shrink();
    }
    return Container(
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: AppColors.background,
        borderRadius: BorderRadius.circular(AppRadius.card),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: <Widget>[
          Text(
            pin.name,
            style: const TextStyle(
              fontSize: 15,
              fontWeight: FontWeight.w700,
              color: AppColors.text,
            ),
          ),
          if ((pin.address ?? '').isNotEmpty) ...<Widget>[
            const SizedBox(height: 4),
            Text(
              pin.address!,
              style: const TextStyle(fontSize: 12, color: AppColors.muted),
            ),
          ],
          const SizedBox(height: AppSpacing.md),
          Row(
            children: <Widget>[
              Expanded(
                child: OutlinedButton(
                  onPressed: () => _openBranch(pin),
                  child: Text(l10n.t('branches.details')),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: FilledButton.icon(
                  onPressed: pin.point == null
                      ? null
                      : () => _openDirections(pin),
                  icon: const Icon(Icons.directions_rounded, size: 18),
                  label: Text(l10n.t('branches.directions')),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
