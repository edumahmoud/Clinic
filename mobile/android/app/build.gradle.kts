plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
    // Firebase: turns google-services.json into the resources the messaging plugin reads.
    id("com.google.gms.google-services")
}

android {
    namespace = "com.clinicflow.itqan"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        // flutter_local_notifications draws the notification Android will not draw
        // itself while the app is in front, and it needs the newer java.time on the
        // Android versions this app still supports.
        isCoreLibraryDesugaringEnabled = true
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        // TODO: Specify your own unique Application ID (https://developer.android.com/studio/build/application-id.html).
        // A centre's build carries its own id (passed by tools/build_center.sh),
        // so two centres can sit side by side on one phone.
        applicationId = (project.findProperty("appPackageId") as String?)
            ?: "com.clinicflow.itqan"
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        // 23 rather than Flutter's default 24, so the app installs on the older
        // phones still in use in the clinics.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    // Older Android phones reject an APK that carries only the v2/v3 signature
    // scheme, so the v1 (JAR) signature is written as well.
    signingConfigs {
        getByName("debug") {
            enableV1Signing = true
            enableV2Signing = true
        }

        // The release keystore, when the build is given one: the runner writes it to a
        // temporary file and passes its path and passwords as Gradle properties. Without
        // them the release build type stays on the debug key, which is fine for a check
        // build but never updates an install signed with the real key.
        val keyStorePath = (project.findProperty("releaseKeyStorePath") as String?)
        if (keyStorePath != null && keyStorePath.isNotBlank()) {
            create("release") {
                storeFile = file(keyStorePath)
                storePassword = project.findProperty("releaseKeyStorePassword") as String?
                keyAlias = project.findProperty("releaseKeyAlias") as String?
                keyPassword = project.findProperty("releaseKeyPassword") as String?
                enableV1Signing = true
                enableV2Signing = true
            }
        }
    }

    // Native libs are stored compressed inside the APK so the file stays small
    // enough to hand over in one piece; Android extracts them at install time.
    packaging {
        jniLibs {
            useLegacyPackaging = true
        }
    }

    buildTypes {
        release {
            // The centre's own key when the build was given one, otherwise the debug key
            // so `flutter run --release` still works on a machine that has no keystore.
            signingConfig = signingConfigs.findByName("release") ?: signingConfigs.getByName("debug")
            // R8 shrinking is off on purpose: this build box has one CPU and R8 alone
            // outruns the build window, so the review APK ships unshrunk.
            isMinifyEnabled = false
            isShrinkResources = false
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

// Flutter's tool rewrites the defaultConfig block on every build, so the lower
// minSdk is set again here, after everything else: Android 6 phones are still
// in the clinics, and a minSdk below 24 also turns on the v1 (JAR) signature
// that old installers insist on.
android {
    defaultConfig {
        minSdk = flutter.minSdkVersion
    }
}

dependencies {
    // flutter_local_notifications draws on the phone itself; the desugared library is
    // what lets it use java.time on the Android versions this app still runs on.
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.5")
}
