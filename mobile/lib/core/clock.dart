/// The moment the screens compute against.
///
/// A countdown read straight from `DateTime.now()` is right on a phone and
/// wrong in a golden image, which would then differ every day it is compared.
/// A screen asks this for the time; a test pins it and puts it back.
DateTime Function() appNow = DateTime.now;
