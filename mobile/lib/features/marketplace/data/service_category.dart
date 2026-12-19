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
  'filling': <String>['حشو', 'تسوس', 'filling', 'caries'],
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
  'gum': <String>['لثة', 'جذور', 'عصب', 'تنظيف', 'gum', 'perio', 'root', 'canal', 'clean'],
};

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
