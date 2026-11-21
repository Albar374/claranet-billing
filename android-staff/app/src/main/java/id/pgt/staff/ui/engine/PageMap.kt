package id.pgt.staff.ui.engine

import android.annotation.SuppressLint
import android.content.Context
import android.view.MotionEvent
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Directions
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import id.pgt.staff.BuildConfig
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.ui.draw.clip
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.data.PageLink
import id.pgt.staff.data.arr
import id.pgt.staff.data.int
import id.pgt.staff.data.num
import id.pgt.staff.data.obj
import id.pgt.staff.data.objs
import id.pgt.staff.data.str
import id.pgt.staff.data.toDoubleOrNull
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonObject
import org.osmdroid.config.Configuration
import org.osmdroid.tileprovider.tilesource.TileSourceFactory
import org.osmdroid.util.BoundingBox
import org.osmdroid.util.GeoPoint
import org.osmdroid.views.CustomZoomButtonsController
import org.osmdroid.views.MapView
import org.osmdroid.views.overlay.Marker
import org.osmdroid.views.overlay.Polyline
import java.io.File

private data class MapMarker(val point: GeoPoint, val title: String, val subtitle: String?, val tone: String?, val link: PageLink?)

private var osmReady = false

/** Konfigurasi osmdroid sekali per proses: user-agent (wajib kebijakan tile OSM) + cache tile di cache aplikasi. */
private fun ensureOsm(context: Context) {
    if (osmReady) return
    val cfg = Configuration.getInstance()
    cfg.load(context, context.getSharedPreferences("osmdroid", Context.MODE_PRIVATE))
    cfg.userAgentValue = "MySkynet/${BuildConfig.VERSION_NAME} (${BuildConfig.APPLICATION_ID})"
    val base = File(context.cacheDir, "osmdroid").apply { mkdirs() }
    cfg.osmdroidBasePath = base
    cfg.osmdroidTileCache = File(base, "tiles").apply { mkdirs() }
    osmReady = true
}

/** Peta OSM (osmdroid): marker berwarna per nada, polyline, fit ke semua titik; klik marker → info + tautan. */
@SuppressLint("ClickableViewAccessibility")
@Composable
fun MapBlock(b: JsonObject, onLink: (PageLink) -> Unit) {
    val context = LocalContext.current
    val height = (b.int("height") ?: 300).coerceIn(160, 800)
    var selected by remember(b) { mutableStateOf<MapMarker?>(null) }
    val markers = remember(b) {
        b.objs("markers").mapNotNull { m ->
            val lat = m.num("lat"); val lng = m.num("lng")
            if (lat == null || lng == null || (lat == 0.0 && lng == 0.0)) null
            else MapMarker(GeoPoint(lat, lng), m.str("title") ?: "", m.str("subtitle"), m.str("tone"), PageLink.of(m["link"]))
        }
    }
    val lines = remember(b) {
        b.objs("lines").mapNotNull { l ->
            val pts = l.arr("points").mapNotNull { p ->
                val a = p as? JsonArray ?: return@mapNotNull (p as? JsonObject)?.let { o -> o.num("lat")?.let { la -> o.num("lng")?.let { GeoPoint(la, it) } } }
                val la = a.getOrNull(0).toDoubleOrNull(); val ln = a.getOrNull(1).toDoubleOrNull()
                if (la != null && ln != null) GeoPoint(la, ln) else null
            }
            if (pts.size < 2) null else Triple(pts, l.str("tone"), l.str("label"))
        }
    }
    // Warna Compose dihitung di sini (composable) lalu dipakai di view.
    val defaultColor = toneColor(null).toArgb()
    val markerColorsUi = markers.map { toneColor(it.tone ?: "primary") }
    val markerColors = markerColorsUi.map { it.toArgb() }
    val lineColors = lines.map { toneColor(it.second ?: "info").toArgb() }
    val fit = b["fit"]?.let { (it as? kotlinx.serialization.json.JsonPrimitive)?.content != "false" } ?: true
    val center = b.obj("center")?.let { c -> c.num("lat")?.let { la -> c.num("lng")?.let { GeoPoint(la, it) } } }
    val zoom = b.int("zoom")

    Column {
        if (markers.isEmpty() && lines.isEmpty() && center == null) {
            Text("Tidak ada titik untuk ditampilkan.", style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted, modifier = Modifier.padding(TgSpace.s3_5))
            return@Column
        }
        AndroidView(
            factory = { ctx ->
                ensureOsm(ctx)
                MapView(ctx).apply {
                    setTileSource(TileSourceFactory.MAPNIK)
                    setMultiTouchControls(true)
                    zoomController.setVisibility(CustomZoomButtonsController.Visibility.SHOW_AND_FADEOUT)
                    isTilesScaledToDpi = true
                    minZoomLevel = 3.0
                    // Geser peta tanpa ikut menggulir halaman.
                    setOnTouchListener { v, e ->
                        if (e.action == MotionEvent.ACTION_DOWN || e.action == MotionEvent.ACTION_MOVE) v.parent?.requestDisallowInterceptTouchEvent(true)
                        false
                    }
                }
            },
            update = { map ->
                if (map.tag === b) return@AndroidView
                // Muat ulang (auto-refresh) hanya mengganti overlay; posisi/zoom pengguna dipertahankan.
                val firstTime = map.tag == null
                map.tag = b
                map.overlays.clear()
                lines.forEachIndexed { i, (pts, _, label) ->
                    map.overlays.add(Polyline(map).apply {
                        setPoints(pts)
                        outlinePaint.color = lineColors[i]
                        outlinePaint.strokeWidth = 6f
                        title = label
                        infoWindow = null
                    })
                }
                markers.forEachIndexed { i, m ->
                    map.overlays.add(Marker(map).apply {
                        position = m.point
                        title = m.title
                        setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_BOTTOM)
                        icon = ContextCompat.getDrawable(context, org.osmdroid.library.R.drawable.marker_default)?.mutate()?.apply { setTint(markerColors.getOrElse(i) { defaultColor }) }
                        infoWindow = null
                        setOnMarkerClickListener { _, mv -> selected = m; mv.controller.animateTo(m.point); true }
                    })
                }
                val all = markers.map { it.point } + lines.flatMap { it.first }
                if (firstTime) {
                    if (fit && all.size >= 2) {
                        val box = BoundingBox.fromGeoPointsSafe(all).increaseByScale(1.15f)
                        if (map.width > 0 && map.height > 0) map.zoomToBoundingBox(box, false, 48)
                        else map.addOnFirstLayoutListener { v, _, _, _, _ -> (v as MapView).zoomToBoundingBox(box, false, 48) }
                    } else {
                        map.controller.setZoom((zoom ?: if (all.size == 1) 16 else 13).toDouble())
                        map.controller.setCenter(center ?: all.firstOrNull() ?: GeoPoint(-2.5, 118.0))
                    }
                }
                map.invalidate()
            },
            onRelease = { it.onDetach() },
            modifier = Modifier.fillMaxWidth().height(height.dp),
        )
        selected?.let { m ->
            TgSeparator()
            // Kartu info marker terpilih (baris ListItem): judul, keterangan, arah, buka tautan, tutup.
            Row(
                Modifier.fillMaxWidth().semantics { liveRegion = LiveRegionMode.Polite }
                    .padding(start = TgSpace.s3_5, end = TgSpace.s1_5, top = TgSpace.s2, bottom = TgSpace.s2),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Box(Modifier.size(12.dp).clip(CircleShape).background(markerColorsUi.getOrElse(markers.indexOf(m)) { TgTheme.colors.color(9) }))
                Spacer(Modifier.width(TgSpace.s2_5))
                Column(Modifier.weight(1f)) {
                    Text(m.title.ifBlank { "Titik" }, style = TgTheme.type.label(4), color = TgTheme.colors.color)
                    m.subtitle?.let { Text(it, style = TgTheme.type.body(2), color = TgTheme.colors.colorMuted) }
                }
                TgIconButton(Icons.Outlined.Directions, "Buka di aplikasi peta", { openMap(context, m.point.latitude, m.point.longitude) })
                m.link?.let { l -> TgButton("Buka", { onLink(l) }, theme = TgTint.Blue, variant = TgButtonVariant.Chromeless, size = TgControlSize.S3) }
                TgIconButton(Icons.Outlined.Close, "Tutup info titik", { selected = null })
            }
        }
    }
}
