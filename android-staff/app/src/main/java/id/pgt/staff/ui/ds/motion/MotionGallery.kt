package id.pgt.staff.ui.ds.motion

import androidx.compose.animation.AnimatedContent
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Bolt
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.unit.dp
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSectionHeader
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint

/** Demo semua pola motion/3D. Dipasang oleh koordinator (galeri/preview). */
@Composable
fun MotionGallery() {
    val c = TgTheme.colors
    val scroll = rememberScrollState()
    val haptics = rememberTgHaptics()
    val cardShape = RoundedCornerShape(TgRadius.r6)
    Column(
        Modifier
            .fillMaxSize()
            .verticalScroll(scroll),
    ) {
        // Hero: aurora + orb melayang + parallax
        TgAuroraBackground(Modifier.fillMaxWidth().height(260.dp)) {
            Column(
                Modifier.align(Alignment.Center).parallax(scroll, 0.35f, fade = true),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                TgOrb3D(size = 120.dp, contentDescription = "Logo MySkynet") {
                    Icon(Icons.Filled.Bolt, null, tint = Color.White, modifier = Modifier.size(40.dp))
                }
                Spacer(Modifier.height(TgSpace.s3))
                Text("MySkynet", style = TgTheme.type.h3, color = c.color)
            }
        }

        Column(Modifier.padding(TgSpace.s3_5), verticalArrangement = Arrangement.spacedBy(TgSpace.s4)) {
            TgSectionHeader("Statistik")
            var hadir by remember { mutableIntStateOf(1284) }
            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s3), verticalAlignment = Alignment.CenterVertically) {
                TgAnimatedCounter(hadir)
                TgButton("+17", onClick = { hadir += 17; haptics.tick() })
            }

            TgSectionHeader("Kartu tilt + sheen")
            TgCard(
                Modifier.fillMaxWidth().tilt3d(shape = cardShape).shimmerSheen(shape = cardShape),
                radius = TgRadius.r6,
                elevate = true,
            ) {
                Text("Geser jari di atas kartu", style = TgTheme.type.h6, color = c.color)
                Text("Tilt ±10°, kembali ke 0 saat dilepas.", style = TgTheme.type.small, color = c.colorMuted)
            }

            TgSectionHeader("Step & press")
            val src = remember { MutableInteractionSource() }
            Box(
                Modifier
                    .fillMaxWidth()
                    .height(72.dp)
                    .pressDepth(src, cardShape)
                    .clickable(src, indication = null, role = Role.Button) { haptics.confirm() },
                contentAlignment = Alignment.Center,
            ) {
                TgGlassSurface(Modifier.fillMaxSize(), cardShape) {
                    Text("Tekan saya", Modifier.align(Alignment.Center), style = TgTheme.type.h6, color = c.color)
                }
            }

            TgSectionHeader("Flip")
            var flipped by remember { mutableStateOf(false) }
            TgFlipCard(
                flipped,
                Modifier.fillMaxWidth().height(110.dp).clickable(role = Role.Button) { flipped = !flipped; haptics.tick() },
                front = { TgCard(Modifier.fillMaxSize(), theme = TgTint.Blue) { Text("Depan — ketuk", color = c.color) } },
                back = { TgCard(Modifier.fillMaxSize(), theme = TgTint.Green) { Text("Belakang", color = c.color) } },
            )

            TgSectionHeader("Daftar bertahap")
            TgStaggered(listOf("Absensi", "Cuti", "Lembur", "Slip gaji")) { _, label ->
                TgCard(Modifier.fillMaxWidth()) { Text(label, color = c.color) }
            }

            TgSectionHeader("Tab kubus")
            TgCubeTabs(listOf("Harian", "Mingguan", "Bulanan"), Modifier.height(180.dp)) { page ->
                TgCard(Modifier.fillMaxWidth().height(120.dp), theme = listOf(TgTint.Blue, TgTint.Purple, TgTint.Teal)[page]) {
                    Text("Halaman ${page + 1}", color = c.color)
                }
            }

            TgSectionHeader("Transisi layar")
            var step by remember { mutableIntStateOf(0) }
            var forward by remember { mutableStateOf(true) }
            val reduce = LocalTgMotion.current.reduced
            AnimatedContent(step, transitionSpec = { tgScreenTransform(forward, reduce) }, label = "screen") { s ->
                TgCard(Modifier.fillMaxWidth().height(90.dp).tgScreenDepth(this, forward)) {
                    Text("Layar ${s + 1}", style = TgTheme.type.h6, color = c.color)
                }
            }
            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                TgButton("Kembali", onClick = { forward = false; step = (step + 2) % 3 })
                TgButton("Lanjut", onClick = { forward = true; step = (step + 1) % 3 }, theme = TgTint.Blue, solid = true)
            }
            Spacer(Modifier.height(TgSpace.s8))
        }
    }
}
