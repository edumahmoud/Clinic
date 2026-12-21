import 'package:flutter/material.dart';

import '../models/marketplace.dart';

/// The department a service belongs to, exactly as the API names it.
///
/// The API sends the department on every service and on every offering, so the
/// app shows that name as it arrives. It never guesses a department from a
/// service's name: a guess put a service in a department the centre does not
/// have, and it disagreed with what the centre itself had chosen.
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

/// The department whose words appear in [name], or null when none does.
///
/// Only the department's picture asks this: the photographs the client supplied
/// are filed under their department, and the name the centre typed is what ties
/// the two together. A name the app cannot place keeps its icon.
String? matchCategoryName(String name) {
  final String text = name.toLowerCase();
  for (final String category in _photoKeys) {
    for (final String hint in _hints[category] ?? const <String>[]) {
      if (text.contains(hint)) {
        return category;
      }
    }
  }
  return null;
}

/// The departments the client supplied a photograph for.
const List<String> _photoKeys = <String>[
  'exam',
  'filling',
  'surgery',
  'ortho',
  'cosmetic',
  'kids',
  'gum',
];

/// The words that place a department name beside one of the photographs.
const Map<String, List<String>> _hints = <String, List<String>>{
  'exam': <String>['كشف', 'فحص', 'استشار', 'exam', 'checkup', 'consult'],
  'filling': <String>['حشو', 'تسوس', 'تركيب', 'filling', 'caries'],
  'surgery': <String>['جراح', 'خلع', 'زرع', 'surgery', 'extract', 'implant'],
  'ortho': <String>['تقويم', 'ortho', 'align'],
  'cosmetic': <String>[
    'تجميل',
    'تبييض',
    'فينير',
    'هوليوود',
    'cosmetic',
    'whiten',
    'veneer',
  ],
  'kids': <String>['أطفال', 'اطفال', 'طفل', 'kids', 'child', 'pedo'],
  'gum': <String>[
    'لثة',
    'جذور',
    'عصب',
    'تنظيف',
    'gum',
    'perio',
    'root',
    'canal',
    'clean',
  ],
};

/// The picture that stands for a category: the client's own artwork, one file
/// per department. The chips on the home page and the cards on the departments
/// page show the same picture, so a department looks the same wherever it
/// appears.
const Map<String, String> _images = <String, String>{
  'exam': 'checkup',
  'filling': 'filling',
  'surgery': 'surgery',
  'ortho': 'ortho',
  'cosmetic': 'cosmetic',
  'kids': 'kids',
  'gum': 'gum',
};

/// The asset path for a category, or null when the API sent a category the app
/// has no picture for.
String? categoryImage(String? category) {
  final file = category == null ? null : _images[category];
  return file == null ? null : 'assets/categories/img-$file.png';
}

/// The word the client uses for a category, for screens that need it without a
/// translation lookup.
String categoryLabelKey(String category) => 'cat.$category';

/// The icon that stands for a department the API named.
///
/// There is no picture for a department in the API, so each one wears a fixed
/// icon picked from its name; anything unrecognised gets the clinic's own.
IconData categoryIconFor(String name) {
  final String text = name.toLowerCase();
  for (final MapEntry<String, IconData> entry in _icons.entries) {
    if (text.contains(entry.key)) {
      return entry.value;
    }
  }
  return Icons.medical_services_outlined;
}

const Map<String, IconData> _icons = <String, IconData>{
  'تقويم': Icons.straighten_rounded,
  'جراح': Icons.content_cut_rounded,
  'جذور': Icons.healing_rounded,
  'تركيب': Icons.workspaces_outline,
  'أطفال': Icons.child_care_rounded,
  'اطفال': Icons.child_care_rounded,
  'لثة': Icons.bloodtype_outlined,
  'حشو': Icons.auto_fix_high_rounded,
  'تجميل': Icons.auto_awesome_outlined,
  'تبييض': Icons.auto_awesome_outlined,
  'كشف': Icons.search_rounded,
  'استشار': Icons.forum_outlined,
  'عصب': Icons.healing_rounded,
  'ortho': Icons.straighten_rounded,
  'surg': Icons.content_cut_rounded,
  'kids': Icons.child_care_rounded,
  'gum': Icons.bloodtype_outlined,
  'fill': Icons.auto_fix_high_rounded,
  'cosm': Icons.auto_awesome_outlined,
  'exam': Icons.search_rounded,
};
