import java.security.MessageDigest
import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("org.jetbrains.kotlin.plugin.compose")
    id("org.jetbrains.kotlin.plugin.serialization")
}

// Kunci rilis dibaca dari keystore.properties (tidak di-commit). Tanpa file itu,
// build rilis tetap jalan tapi memakai kunci debug.
val keystoreProps = Properties().apply {
    val f = rootProject.file("keystore.properties")
    if (f.exists()) f.inputStream().use { load(it) }
}

android {
    namespace = "id.pgt.staff"
    compileSdk = 36

    defaultConfig {
        applicationId = "id.pgt.staff"
        minSdk = 26
        targetSdk = 35
        versionCode = 13
        versionName = "1.6.5"
    }

    // Satu kode, tiga merek. skynet = rilis utama (id.pgt.staff, MySkynet); clara = ClaraNET; pgt = PGT Staf.
    // Resource khusus merek ada di src/<merek>/res (menimpa nama yang sama di main).
    flavorDimensions += "brand"
    productFlavors {
        create("skynet") {
            dimension = "brand"
            isDefault = true
            applicationId = "id.pgt.staff"
            resValue("string", "app_name", "MySkynet")
            buildConfigField("String", "APP_NAME", "\"MySkynet\"")
            buildConfigField("String", "BRAND", "\"skynet\"")
            buildConfigField("String", "DEFAULT_SERVER", "\"https://demo-skynet.103-250-14-70.sslip.io\"")
            buildConfigField("String", "APK_FILE", "\"MySkynet.apk\"")
        }
        create("clara") {
            dimension = "brand"
            applicationId = "id.claranet.staff"
            resValue("string", "app_name", "ClaraNET")
            buildConfigField("String", "APP_NAME", "\"ClaraNET\"")
            buildConfigField("String", "BRAND", "\"clara\"")
            buildConfigField("String", "DEFAULT_SERVER", "\"https://billing.103-67-88-125.sslip.io\"")
            buildConfigField("String", "APK_FILE", "\"ClaraNET.apk\"")
        }
        create("pgt") {
            dimension = "brand"
            applicationId = "id.pandawa.staff"
            resValue("string", "app_name", "PGT Staf")
            buildConfigField("String", "APP_NAME", "\"PGT Staf\"")
            buildConfigField("String", "BRAND", "\"pgt\"")
            buildConfigField("String", "DEFAULT_SERVER", "\"https://pgt-billing.103-250-14-70.sslip.io\"")
            buildConfigField("String", "APK_FILE", "\"PGT-Staf.apk\"")
        }
    }

    signingConfigs {
        if (keystoreProps.getProperty("storeFile") != null) {
            create("release") {
                storeFile = file(keystoreProps.getProperty("storeFile"))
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
            // HP sungguhan = ARM; library native x86 (emulator) hanya ikut di build debug.
            ndk { abiFilters += listOf("arm64-v8a", "armeabi-v7a") }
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

// face-api.js + model diambil dari aplikasi web billing agar descriptor wajah identik.
val copyFaceAssets by tasks.registering(Copy::class) {
    from(rootProject.file("../billing/public/vendor/face-api")) {
        include("face-api.min.js", "models/**")
    }
    into(layout.projectDirectory.dir("src/main/assets/face/vendor"))
}
tasks.named("preBuild") { dependsOn(copyFaceAssets) }

// Terbitkan APK rilis satu merek + {slug}.json (versi & sha256) untuk tombol download dan auto-update.
fun publishBrandApk(flavor: String, outDir: File, slug: String) {
    val apk = layout.buildDirectory.file("outputs/apk/$flavor/release/app-$flavor-release.apk").get().asFile
    outDir.mkdirs()
    val target = File(outDir, "$slug.apk")
    apk.copyTo(target, overwrite = true)
    val sha = MessageDigest.getInstance("SHA-256").digest(target.readBytes())
        .joinToString("") { "%02x".format(it) }
    val cfg = android.defaultConfig
    val notes = (findProperty("releaseNotes") as String? ?: "").replace("\\", "\\\\").replace("\"", "\\\"")
    val min = (findProperty("minVersionCode") as String?)?.toInt() ?: 0
    File(outDir, "$slug.json").writeText(
        """{"version_code":${cfg.versionCode},"version_name":"${cfg.versionName}","min_version_code":$min,"notes":"$notes","sha256":"$sha"}""" + "\n",
        Charsets.UTF_8,
    )
    println("Diterbitkan: ${target.path} versi ${cfg.versionName} (${cfg.versionCode}) sha256=$sha")
}

// MySkynet ke billing: ./gradlew publishApk -PreleaseNotes="..." [-PminVersionCode=N untuk update wajib]
val publishApk by tasks.registering {
    dependsOn("assembleSkynetRelease")
    doLast { publishBrandApk("skynet", rootProject.file("../billing/public/downloads"), "myskynet") }
}

// ClaraNET: hasil ke android-staff/build/brand-out (tidak di-commit), lalu diunggah ke server ClaraNet
// (storage/app/staff-app/claranet.apk + claranet.json). Parameter sama dengan publishApk.
val publishClaraApk by tasks.registering {
    dependsOn("assembleClaraRelease")
    doLast { publishBrandApk("clara", rootProject.layout.buildDirectory.dir("brand-out").get().asFile, "claranet") }
}

// PGT: hasil ke android-staff/build/brand-out/pgt-staf.apk + pgt-staf.json (staff_app_slug = pgt-staf).
val publishPgtApk by tasks.registering {
    dependsOn("assemblePgtRelease")
    doLast { publishBrandApk("pgt", rootProject.layout.buildDirectory.dir("brand-out").get().asFile, "pgt-staf") }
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
    implementation("androidx.webkit:webkit:1.14.0")

    implementation("org.jetbrains.kotlinx:kotlinx-serialization-json:1.9.0")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.10.2")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-play-services:1.10.2")
    implementation("com.squareup.okhttp3:okhttp:4.12.0")
    implementation("io.coil-kt:coil-compose:2.7.0")
    // Peta halaman native (blok `map`): tile OpenStreetMap tanpa API key.
    implementation("org.osmdroid:osmdroid-android:6.1.20")
    // CCTV: pemutar HLS live & playback dari mesin CCTV.
    val media3 = "1.8.0"
    implementation("androidx.media3:media3-exoplayer:$media3")
    implementation("androidx.media3:media3-exoplayer-hls:$media3")
    implementation("androidx.media3:media3-ui:$media3")

    val camerax = "1.4.2"
    implementation("androidx.camera:camera-core:$camerax")
    implementation("androidx.camera:camera-camera2:$camerax")
    implementation("androidx.camera:camera-lifecycle:$camerax")
    implementation("androidx.camera:camera-view:$camerax")
    implementation("com.google.mlkit:face-detection:16.1.7")
    implementation("com.google.android.gms:play-services-location:21.3.0")
}
