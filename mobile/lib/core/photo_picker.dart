import 'dart:typed_data';

import 'package:image_picker/image_picker.dart';

/// Where a picture comes from.
enum PhotoSource { gallery, camera }

/// A picture the patient chose, before it goes anywhere.
class PickedPhoto {
  const PickedPhoto({required this.bytes, required this.filename});

  final Uint8List bytes;
  final String filename;

  /// The API refuses anything over two megabytes, so the screen can say so
  /// before spending the patient's data on a request that will bounce.
  bool get fitsUpload => bytes.lengthInBytes <= 2 * 1024 * 1024;
}

/// The phone's own picker, behind one method so a test can stand in for it.
class PhotoPicker {
  const PhotoPicker();

  /// Replaced in tests; nothing else changes it.
  static PhotoPicker instance = const PhotoPicker();

  Future<PickedPhoto?> pick(PhotoSource source) async {
    final XFile? file = await ImagePicker().pickImage(
      source: source == PhotoSource.camera
          ? ImageSource.camera
          : ImageSource.gallery,
      // Large enough for a face, small enough to upload on a phone network.
      maxWidth: 1600,
      imageQuality: 88,
    );
    if (file == null) {
      return null;
    }
    return PickedPhoto(bytes: await file.readAsBytes(), filename: file.name);
  }
}
