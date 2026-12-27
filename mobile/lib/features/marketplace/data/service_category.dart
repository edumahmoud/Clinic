import '../models/marketplace.dart';

/// The department a service belongs to, exactly as the API names it.
///
/// The API sends the department on every service and on every offering, so the
/// app shows that name as it arrives. It never guesses a department from a
/// service's name, and it keeps no list of departments of its own: a dental
/// clinic, a lab and a multi-specialty centre all send their own.
String categoryOf(ProviderService service) => (service.category ?? '').trim();

/// The department an offering belongs to: its own field first, then the
/// service it points at.
String categoryOfOffering(ClinicCatalogue catalogue, Offering offering) {
  final String own = (offering.category ?? '').trim();
  if (own.isNotEmpty) {
    return own;
  }
  final ProviderService? service = catalogue.serviceFor(offering);
  return service == null ? '' : categoryOf(service);
}

/// The departments the catalogue actually has, in the order the API lists them:
/// the centre's own order, never a list of slugs kept in the app.
List<String> categoriesOf(ClinicCatalogue catalogue) {
  final List<String> order = <String>[];
  for (final Offering offering in catalogue.offerings) {
    final String category = categoryOfOffering(catalogue, offering);
    if (category.isNotEmpty && !order.contains(category)) {
      order.add(category);
    }
  }
  return order;
}
