package id.pgt.pelanggan.ui.auth

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import id.pgt.pelanggan.BuildConfig
import id.pgt.pelanggan.R
import id.pgt.pelanggan.ui.common.Brand

/** Layar pembuka saat sesi diperiksa. [offlineMessage] != null → server tak terjangkau. */
@Composable
fun SplashScreen(offlineMessage: String? = null, onRetry: () -> Unit = {}, onLogout: () -> Unit = {}) {
    Box(
        Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Brand.primary, Brand.primaryDark))),
        contentAlignment = Alignment.Center,
    ) {
        Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center, modifier = Modifier.padding(32.dp)) {
            Box(
                Modifier.size(112.dp).background(Color.White, RoundedCornerShape(28.dp)).padding(16.dp),
                contentAlignment = Alignment.Center,
            ) {
                Image(painterResource(R.drawable.skynet_logo), contentDescription = BuildConfig.APP_NAME)
            }
            Spacer(Modifier.height(20.dp))
            Text(BuildConfig.APP_NAME, color = Color.White, style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
            Spacer(Modifier.height(24.dp))
            if (offlineMessage == null) {
                CircularProgressIndicator(color = Color.White, strokeWidth = 3.dp, modifier = Modifier.size(28.dp))
            } else {
                Text(offlineMessage, color = Color.White, textAlign = TextAlign.Center)
                Spacer(Modifier.height(16.dp))
                Button(onClick = onRetry, colors = ButtonDefaults.buttonColors(containerColor = Color.White, contentColor = Brand.primaryDark)) {
                    Text("Coba lagi")
                }
                TextButton(onClick = onLogout) { Text("Keluar", color = Color.White) }
            }
        }
    }
}
