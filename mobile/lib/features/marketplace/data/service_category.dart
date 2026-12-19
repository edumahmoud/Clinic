import 'package:flutter/material.dart';

import '../models/marketplace.dart';

/// The categories a centre's services fall into, in the order the chips show
/// them: the client's seven, then everything else. The API has no category
/// field yet; the slug travels on the service when it arrives, and until then
/// the name decides.
const List<String> serviceCategories = <String>[
  'exam',
  'filling',
  'surgery',
  'ortho',
  'cosmetic',
  'kids',
  'gum',
];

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

/// The category whose words appear in [name], or null when none does.
///
/// The departments row asks this of the name the API sent: a department the app
/// can place wears that category's picture, and one it cannot keeps its icon.
String? matchCategoryName(String name) {
  final String text = name.toLowerCase();
  for (final String category in serviceCategories) {
    for (final String hint in _hints[category] ?? const <String>[]) {
      if (text.contains(hint)) {
        return category;
      }
    }
  }
  return null;
}

/// Which chip a service belongs under.
String categoryOf(ProviderService service) {
  final declared = (service.category ?? '').trim().toLowerCase();
  if (declared.isNotEmpty) {
    return declared;
  }
  return categoryOfName('${service.nameAr} ${service.nameEn}');
}

/// The same guess from a name alone, for the screens that only carry the name
/// of what was booked.
String categoryOfName(String text) {
  final name = text.toLowerCase();
  for (final String category in serviceCategories) {
    for (final String hint in _hints[category] ?? const <String>[]) {
      if (name.contains(hint)) {
        return category;
      }
    }
  }
  return 'exam';
}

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
