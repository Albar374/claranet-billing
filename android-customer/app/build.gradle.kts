import java.security.MessageDigest
import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("org.jetbrains.kotlin.plugin.compose")
    id("org.jetbrains.kotlin.plugin.serialization")
}

// Kunci rilis: android-customer/keystore.properties, bila tidak ada pakai milik aplikasi staf
// (../android-staff/keystore.properties). storeFile relatif terhadap folder file properties itu.
// Tanpa keduanya, build rilis tetap jalan tapi memakai kunci debug.
val keystoreFile: File? = listOf(
    rootProject.file("keystore.properties"),
    rootProject.file("../android-staff/keystore.properties"),
).firstOrNull { it.exists() }
val keystoreProps = Properties().apply {
    keystoreFile?.inputStream()?.use { load(it) }
}

android {
    namespace = "id.pgt.pelanggan"
    compileSdk = 36

    defaultConfig {
        applicationId = "id.pgt.pelanggan"
        minSdk = 26
        targetSdk = 35
        versionCode = 5
        versionName = "1.4.0"
    }

    // Satu kode, tiga merek (skynet, clara, pgt). Resource khusus merek ada di src/<merek>/res (menimpa nama yang sama di main).
    flavorDimensions += "brand"
    productFlavors {
        create("skynet") {
            dimension = "brand"
            isDefault = true
            applicationId = "id.pgt.pelanggan"
            resValue("string", "app_name", "MySkynet Pelanggan")
            buildConfigField("String", "APP_NAME", "\"MySkynet Pelanggan\"")
            buildConfigField("String", "BRAND", "\"skynet\"")
            buildConfigField("String", "DEFAULT_SERVER", "\"https://demo-skynet.103-250-14-70.sslip.io\"")
            buildConfigField("String", "APK_FILE", "\"MySkynet-Pelanggan.apk\"")
        }
        create("clara") {
            dimension = "brand"
            applicationId = "id.claranet.pelanggan"
            resValue("string", "app_name", "ClaraNET Pelanggan")
            buildConfigField("String", "APP_NAME", "\"ClaraNET Pelanggan\"")
            buildConfigField("String", "BRAND", "\"clara\"")
            buildConfigField("String", "DEFAULT_SERVER", "\"https://billing.103-67-88-125.sslip.io\"")
            buildConfigField("String", "APK_FILE", "\"ClaraNET-Pelanggan.apk\"")
        }
        create("pgt") {
            dimension = "brand"
            applicationId = "id.pandawa.pelanggan"
            resValue("string", "app_name", "PGT Pelanggan")
            buildConfigField("String", "APP_NAME", "\"PGT Pelanggan\"")
            buildConfigField("String", "BRAND", "\"pgt\"")
            buildConfigField("String", "DEFAULT_SERVER", "\"https://pgt-billing.103-250-14-70.sslip.io\"")
            buildConfigField("String", "APK_FILE", "\"PGT-Pelanggan.apk\"")
        }
    }

    signingConfigs {
        val storePath = keystoreProps.getProperty("storeFile")
        if (storePath != null && keystoreFile != null) {
            create("release") {
                val raw = File(storePath)
                storeFile = if (raw.isAbsolute) raw else File(keystoreFile.parentFile, storePath)
                storePassword = keystoreProps.getProperty("storePassword")
                keyAlias = keystoreProps.getProperty("keyAlias")
                keyPassword = keystoreProps.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            signingConfig = signingConfigs.findByName("release") ?: signingConfigs.getByName("debug")
        }
        debug {
            applicationIdSuffix = ".debug"
            versionNameSuffix = "-debug"
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    kotlin { jvmToolchain(17) }

    buildFeatures {
        compose = true
        buildConfig = true
        resValues = true
    }
    packaging {
        resources.excludes += "/META-INF/{AL2.0,LGPL2.1}"
    }
}

// Terbitkan APK rilis satu merek ke android-customer/build/brand-out/<APK_FILE> + <nama>.json
// (versi & sha256). Tidak diunggah ke mana pun.
// Pakai: ./gradlew publishSkynetApk -PreleaseNotes="..." [-PminVersionCode=N untuk update wajib]
fun publishBrandApk(flavor: String, apkName: String) {
    val apk = layout.buildDirectory.file("outputs/apk/$flavor/release/app-$flavor-release.apk").get().asFile
    val outDir = rootProject.layout.buildDirectory.dir("brand-out").get().asFile
    outDir.mkdirs()
    val target = File(outDir, apkName)
    apk.copyTo(target, overwrite = true)
    val sha = MessageDigest.getInstance("SHA-256").digest(target.readBytes())
        .joinToString("") { "%02x".format(it) }
    val cfg = android.defaultConfig
    val notes = (findProperty("releaseNotes") as String? ?: "").replace("\\", "\\\\").replace("\"", "\\\"")
    val min = (findProperty("minVersionCode") as String?)?.toInt() ?: 0
    File(outDir, apkName.removeSuffix(".apk") + ".json").writeText(
        """{"version_code":${cfg.versionCode},"version_name":"${cfg.versionName}","min_version_code":$min,"notes":"$notes","sha256":"$sha","size":${target.length()}}""" + "\n",
        Charsets.UTF_8,
    )
    println("Diterbitkan: ${target.path} versi ${cfg.versionName} (${cfg.versionCode}) sha256=$sha")
}

val publishSkynetApk by tasks.registering {
    dependsOn("assembleSkynetRelease")
    doLast { publishBrandApk("skynet", "MySkynet-Pelanggan.apk") }
}

val publishClaraApk by tasks.registering {
    dependsOn("assembleClaraRelease")
    doLast { publishBrandApk("clara", "ClaraNET-Pelanggan.apk") }
}

val publishPgtApk by tasks.registering {
    dependsOn("assemblePgtRelease")
    doLast { publishBrandApk("pgt", "PGT-Pelanggan.apk") }
}

dependencies {
    val composeBom = platform("androidx.compose:compose-bom:2025.08.00")
    implementation(composeBom)
    implementation("androidx.compose.ui:ui")
    implementation("androidx.compose.ui:ui-tooling-preview")
    implementation("androidx.compose.material3:material3")
    implementation("androidx.compose.material:material-icons-extended")
    debugImplementation("androidx.compose.ui:ui-tooling")

    implementation("androidx.core:core-ktx:1.16.0")
    implementation("androidx.activity:activity-compose:1.10.1")
    implementation("androidx.lifecycle:lifecycle-runtime-compose:2.9.2")
    implementation("androidx.lifecycle:lifecycle-viewmodel-compose:2.9.2")
    implementation("androidx.navigation:navigation-compose:2.9.3")

    implementation("org.jetbrains.kotlinx:kotlinx-serialization-json:1.9.0")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.10.2")
    implementation("com.squareup.okhttp3:okhttp:4.12.0")
    implementation("io.coil-kt:coil-compose:2.7.0")
    implementation("com.google.zxing:core:3.5.3") // QRIS: QR dibuat lokal (ui/billing)
    implementation("androidx.work:work-runtime-ktx:2.12.0") // notifikasi HP: polling feed (notify/)
}
