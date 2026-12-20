import '../../marketplace/data/marketplace_repository.dart';
import '../../marketplace/models/marketplace.dart';
import '../models/appointment.dart';

/// An appointment with the names a patient recognises.
///
/// The API's appointment carries ids only, because the booking service does not
/// join the catalogue. The names come from the clinic's catalogue, which the app
/// already caches, and a lookup that fails leaves them empty rather than blocking
/// the screen.
class AppointmentView {
  const AppointmentView({
    required this.appointment,
    this.providerName,
    this.doctorName,
    this.branchName,
    this.serviceName,
    this.doctorId,
    this.doctorGender,
    this.doctorPhotoUrl,
    this.doctorSpecialty,
  });

  final Appointment appointment;
  final String? providerName;
  final String? doctorName;
  final String? branchName;
  final String? serviceName;
  final String? doctorId;
  final String? doctorGender;
  final String? doctorPhotoUrl;

  /// The doctor's own specialty, from the booking's `doctor_specialty` and
  /// then from the offering. It is what sits under the doctor's name: the
  /// centre's name belongs to the page's header, not under a person's name.
  final String? doctorSpecialty;
}

class AppointmentPresenter {
  AppointmentPresenter(this._marketplace, this.locale);

  final MarketplaceRepository _marketplace;

  /// The language the screen is in. A service has a name in each, and the card
  /// must say the one the patient is reading: the Arabic name on an English
  /// screen is the mix this carries in.
  final String locale;

  String localeOf() => locale;

  Future<AppointmentView> resolve(Appointment appointment) async {
    Offering? offering;
    ProviderService? service;
    String? providerName;

    try {
      final catalogue = (await _marketplace.catalogue(appointment.providerId))
          .value;
      for (final candidate in catalogue.offerings) {
        if (candidate.id == appointment.offeringId) {
          offering = candidate;
          break;
        }
      }
      if (offering != null) {
        service = catalogue.serviceFor(offering);
      }
    } catch (_) {
      // A name is a nicety; the appointment itself is already in hand.
    }

    try {
      final providers = (await _marketplace.providers()).value;
      for (final provider in providers) {
        if (provider.id == appointment.providerId) {
          providerName = provider.displayName;
          break;
        }
      }
    } catch (_) {
      // Same: the card still shows the time and the status.
    }

    return AppointmentView(
      appointment: appointment,
      providerName: providerName,
      // The appointment's own doctor first: the API now sends the name and
      // the picture with the booking, and the catalogue is the older path.
      doctorName: appointment.doctorName ?? offering?.doctorName,
      branchName: offering?.branchName,
      serviceName: service?.name(localeOf()),
      doctorId: offering?.doctorProfileId ?? appointment.doctorProfileId,
      doctorGender: offering?.doctorGender,
      doctorPhotoUrl: appointment.doctorPhotoUrl ?? offering?.doctorPhotoUrl,
      doctorSpecialty: appointment.doctorSpecialty ?? offering?.doctorSpecialty,
    );
  }

  /// Every appointment's names, asked for at once: the list screen does not
  /// need to wait for one card before the next.
  Future<List<AppointmentView>> resolveAll(List<Appointment> appointments) =>
      Future.wait(<Future<AppointmentView>>[
        for (final Appointment appointment in appointments)
          resolve(appointment),
      ]);
}
