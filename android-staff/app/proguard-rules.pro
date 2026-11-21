# Jembatan JavaScript face-api.js (WebView) dipanggil lewat refleksi.
-keepclassmembers class * {
    @android.webkit.JavascriptInterface <methods>;
}
-keepattributes *Annotation*, InnerClasses

# osmdroid (peta halaman native): kelas opsional yang tidak dipakai.
-dontwarn org.osmdroid.**
