import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// The key of the owner, see docs/STORES.md. It is never made here: losing it would end the updates of every phone.
val key = Properties().apply {
    rootProject.file("key.properties").takeIf { it.exists() }?.inputStream()?.use { load(it) }
}
val signed = key.containsKey("storeFile")

android {
    namespace = "net.geckox.sitelog"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        applicationId = "net.geckox.sitelog"
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
        // Only a test against a server on this computer may go without https: flutter build apk -P sitelog.local=true
        manifestPlaceholders["cleartext"] = (findProperty("sitelog.local") == "true").toString()
        manifestPlaceholders["label"] = "Construction"
    }

    // A file for geckox.net: smaller to download, a little larger on the phone. Google Play does this better by itself.
    if (findProperty("sitelog.small") == "true") {
        packaging.jniLibs.useLegacyPackaging = true
        // Flutter is not in it for this kind of processor, so nothing else may claim that it is.
        packaging.jniLibs.excludes += "lib/x86_64/**"
    }

    signingConfigs {
        if (signed) {
            create("owner") {
                storeFile = rootProject.file(key.getProperty("storeFile"))
                storePassword = key.getProperty("storePassword")
                keyAlias = key.getProperty("keyAlias")
                keyPassword = key.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            if (signed) {
                signingConfig = signingConfigs.getByName("owner")
            } else {
                // An app of its own beside the real one, which could not be updated from it.
                signingConfig = signingConfigs.getByName("debug")
                applicationIdSuffix = ".test"
                versionNameSuffix = "-test"
                manifestPlaceholders["label"] = "Construction TEST"
            }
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
