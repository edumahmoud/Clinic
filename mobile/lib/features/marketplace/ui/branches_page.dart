import 'dart:io' show Platform;

import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';

import '../../../app_scope.dart';
import '../../../core/config.dart';
import '../../../core/i18n/l10n.dart';
import '../../../core/links.dart';
import '../../../core/net/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../marketplace/data/marketplace_repository.dart';
import '../../marketplace/models/branch.dart';
import '../../marketplace/models/marketplace.dart';
import '../../marketplace/ui/branch_page.dart';

/// True inside `flutter test`, where there is no network to fetch a tile from.
final bool _underTest = Platform.environment['FLUTTER_TEST'] == 'true';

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

/// Where the centre works: its branches on a map the patient can move.
///
/// The pins come from the offerings the app already has - each one carries its
/// branch with the address, the phone and the week - so the screen needs no
/// route of its own and no key: OpenStreetMap tiles, the app's own name on the
/// requests, and the credit line the tiles require. The map is live: it pans,
/// zooms and answers a tap on a pin. The branches are listed in a sheet under
/// it, because a centre with several branches needs a list as much as a map.
class BranchesPage extends StatefulWidget {
  const BranchesPage({this.providerId, super.key});

  /// A one-centre build carries its own id; the marketplace build passes one.
  final String? providerId;

  @override
  State<BranchesPage> createState() => _BranchesPageState();
}

class _BranchesPageState extends State<BranchesPage> {
  final MapController _controller = MapController();

  bool _loading = true;
  Object? _error;
  List<_Pin> _pins = const <_Pin>[];
  int _chosen = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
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
    final MarketplaceRepository marketplace = AppScope.of(context).marketplace;
    try {
      // The centre's own branch rows first. A branch is the centre's fact, not
      // a consequence of what it sells: the one it has just added and priced
      // nothing at yet is on this screen as soon as the console has it. The
      // offerings were the only place a branch was ever named, so a centre
      // whose offers carried no branch drew «لا توجد فروع بعد» while its
      // console listed the branch as active.
      List<_Pin> pins = const <_Pin>[];
      try {
        pins = _pinsOfBranches(await marketplace.branches(id));
      } on ApiException {
        // An API that predates the branches route, or one that refused the
        // read: the catalogue below still names the branches it sells at.
        pins = const <_Pin>[];
      }
      if (pins.isEmpty) {
        final Cached<ClinicCatalogue> answer = await marketplace.catalogue(id);
        pins = _pinsOf(answer.value);
      }
      if (!mounted) {
        return;
      }
      setState(() {
        _pins = pins;
        _loading = false;
        // The chosen pin is an index into the placed ones, not into all of
        // them: a branch with no coordinates is listed but not on the map.
        _chosen = 0;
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

  /// The centre's branches as the branches route returns them: one pin each,
  /// placed when the centre put coordinates on it and listed under the map
  /// when it did not.
  static List<_Pin> _pinsOfBranches(List<Branch> rows) {
    final List<_Pin> pins = <_Pin>[];
    for (final Branch row in rows) {
      final String name = row.name.trim();
      if (name.isEmpty) {
        continue;
      }
      final double? lat = row.latitude;
      final double? lng = row.longitude;
      pins.add(
        _Pin(
          name: name,
          address: _text(row.address),
          phone: _text(row.phone),
          week: row.openingHours,
          point: lat == null || lng == null ? null : LatLng(lat, lng),
        ),
      );
    }
    return pins;
  }

  static String? _text(String? value) {
    final String text = (value ?? '').trim();
    return text.isEmpty ? null : text;
  }

  /// The offerings grouped by branch, the same way the home page groups them:
  /// the branch name is the key, and the first offering that carries a pin
  /// gives the branch its place on the map. This is the fallback for a centre
  /// whose branches the API does not answer: the offers name the branch they
  /// are sold at.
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

  List<_Pin> get _placed =>
      _pins.where((_Pin pin) => pin.point != null).toList(growable: false);

  /// The phone's own maps app, and the web map when there is none.
  Future<void> _openDirections(_Pin pin) async {
    final LatLng? point = pin.point;
    if (point == null) {
      return;
    }
    await openDirections(point.latitude, point.longitude, label: pin.name);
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
          latitude: pin.point?.latitude,
          longitude: pin.point?.longitude,
        ),
      ),
    );
  }

  void _choose(int index) {
    final List<_Pin> placed = _placed;
    if (index < 0 || index >= placed.length) {
      return;
    }
    setState(() => _chosen = index);
    final LatLng? point = placed[index].point;
    if (point != null) {
      _controller.move(point, _controller.camera.zoom);
    }
  }

  @override
  Widget build(BuildContext context) {
    final L10n l10n = L10n.of(context);
    final List<_Pin> placed = _placed;
    // The sheet lists every branch, the ones on the map first: a branch the
    // centre has not placed on the map yet is still a branch, and hiding it
    // was the screen losing a row the console already showed.
    final List<_Pin> listed = <_Pin>[
      ...placed,
      ..._pins.where((_Pin pin) => pin.point == null),
    ];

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
                          _map(placed),
                          DraggableScrollableSheet(
                            initialChildSize: placed.isEmpty ? 0.6 : 0.34,
                            minChildSize: 0.18,
                            maxChildSize: 0.8,
                            builder:
                                (BuildContext context, ScrollController scroll) =>
                                    _sheet(l10n, scroll, placed, listed),
                          ),
                        ],
                      ),
      ),
    );
  }

  Widget _map(List<_Pin> placed) {
    // Every pin in the frame, not just the first: a centre with three branches
    // opens on the shape they make, and the patient zooms in from there.
    final LatLngBounds? bounds = placed.isEmpty
        ? null
        : LatLngBounds.fromPoints(
            placed.map((_Pin pin) => pin.point!).toList(growable: false),
          );
    final LatLng centre =
        placed.isEmpty ? const LatLng(30.0444, 31.2357) : placed.first.point!;

    return FlutterMap(
      mapController: _controller,
      options: MapOptions(
        initialCenter: centre,
        initialZoom: placed.length <= 1 ? 14 : 12,
        initialCameraFit: bounds == null
            ? null
            : CameraFit.bounds(
                bounds: bounds,
                padding: const EdgeInsets.all(56),
                maxZoom: 15,
              ),
        // The map is the screen: it pans, pinches, turns and answers a tap.
        interactionOptions: const InteractionOptions(
          flags: InteractiveFlag.all,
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
              for (int i = 0; i < placed.length; i++)
                Marker(
                  point: placed[i].point!,
                  width: 48,
                  height: 48,
                  child: GestureDetector(
                    onTap: () => _choose(i),
                    child: Icon(
                      Icons.location_on_rounded,
                      size: 44,
                      color: i == _chosen ? AppColors.primary : AppColors.coral,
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

  Widget _sheet(
    L10n l10n,
    ScrollController scroll,
    List<_Pin> placed,
    List<_Pin> listed,
  ) {
    return Container(
      decoration: const BoxDecoration(
        color: AppColors.background,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
        boxShadow: <BoxShadow>[
          BoxShadow(
            color: Color(0x22000000),
            blurRadius: 18,
            offset: Offset(0, -4),
          ),
        ],
      ),
      child: Column(
        children: <Widget>[
          const SizedBox(height: AppSpacing.sm),
          Container(
            width: 40,
            height: 4,
            decoration: BoxDecoration(
              color: AppColors.border,
              borderRadius: BorderRadius.circular(999),
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          if (placed.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
              child: Text(
                l10n.t('branches.noPin'),
                style: const TextStyle(fontSize: 12, color: AppColors.muted),
              ),
            ),
          Expanded(
            child: ListView.separated(
              controller: scroll,
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.lg,
                AppSpacing.sm,
                AppSpacing.lg,
                AppSpacing.lg,
              ),
              itemCount: listed.length,
              separatorBuilder: (_, __) => const SizedBox(height: AppSpacing.sm),
              itemBuilder: (BuildContext context, int index) {
                final _Pin pin = listed[index];
                final bool chosen = index < placed.length && index == _chosen;
                return Container(
                  padding: const EdgeInsets.all(AppSpacing.md),
                  decoration: BoxDecoration(
                    color: AppColors.background,
                    borderRadius: BorderRadius.circular(AppRadius.card),
                    border: Border.all(
                      color: chosen ? AppColors.primary : AppColors.border,
                    ),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      GestureDetector(
                        onTap: () => _choose(index),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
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
                              const SizedBox(height: 3),
                              Text(
                                pin.address!,
                                style: const TextStyle(
                                  fontSize: 12,
                                  color: AppColors.muted,
                                ),
                              ),
                            ],
                          ],
                        ),
                      ),
                      const SizedBox(height: AppSpacing.sm),
                      Row(
                        children: <Widget>[
                          // The same blank band the home card had: a button's tap target
                          // is taller than its label, and inside a card that reads as an
                          // empty row under the branch.
                          Expanded(
                            child: OutlinedButton(
                              onPressed: () => _openBranch(pin),
                              style: OutlinedButton.styleFrom(
                                minimumSize: const Size(0, 34),
                                visualDensity: VisualDensity.compact,
                              ),
                              child: Text(l10n.t('branches.details')),
                            ),
                          ),
                          if (pin.point != null) ...<Widget>[
                            const SizedBox(width: AppSpacing.sm),
                            Expanded(
                              child: FilledButton.icon(
                                onPressed: () => _openDirections(pin),
                                style: FilledButton.styleFrom(
                                  minimumSize: const Size(0, 34),
                                  visualDensity: VisualDensity.compact,
                                ),
                                icon: const Icon(
                                  Icons.directions_rounded,
                                  size: 18,
                                ),
                                label: Text(l10n.t('branches.directions')),
                              ),
                            ),
                          ],
                        ],
                      ),
                    ],
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}
