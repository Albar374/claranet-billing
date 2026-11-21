package id.pgt.staff.ui.screens.menu

import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Assignment
import androidx.compose.material.icons.automirrored.outlined.Chat
import androidx.compose.material.icons.automirrored.outlined.List
import androidx.compose.material.icons.automirrored.outlined.ReceiptLong
import androidx.compose.material.icons.automirrored.outlined.Send
import androidx.compose.material.icons.automirrored.outlined.ShowChart
import androidx.compose.material.icons.automirrored.outlined.TrendingUp
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.AccountBalanceWallet
import androidx.compose.material.icons.outlined.AccountTree
import androidx.compose.material.icons.outlined.AdminPanelSettings
import androidx.compose.material.icons.outlined.Apps
import androidx.compose.material.icons.outlined.ArrowCircleDown
import androidx.compose.material.icons.outlined.ArrowCircleUp
import androidx.compose.material.icons.outlined.ArrowDownward
import androidx.compose.material.icons.outlined.ArrowUpward
import androidx.compose.material.icons.outlined.AssignmentInd
import androidx.compose.material.icons.outlined.AssignmentTurnedIn
import androidx.compose.material.icons.outlined.Badge
import androidx.compose.material.icons.outlined.Balance
import androidx.compose.material.icons.outlined.BarChart
import androidx.compose.material.icons.outlined.Brush
import androidx.compose.material.icons.outlined.Build
import androidx.compose.material.icons.outlined.Business
import androidx.compose.material.icons.outlined.Campaign
import androidx.compose.material.icons.outlined.CardGiftcard
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Checklist
import androidx.compose.material.icons.outlined.Circle
import androidx.compose.material.icons.outlined.CloudDownload
import androidx.compose.material.icons.outlined.Collections
import androidx.compose.material.icons.outlined.ConfirmationNumber
import androidx.compose.material.icons.outlined.CreditCard
import androidx.compose.material.icons.outlined.CurrencyExchange
import androidx.compose.material.icons.outlined.DateRange
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.Diversity3
import androidx.compose.material.icons.outlined.Dns
import androidx.compose.material.icons.outlined.Draw
import androidx.compose.material.icons.outlined.EditNote
import androidx.compose.material.icons.outlined.EventBusy
import androidx.compose.material.icons.outlined.Extension
import androidx.compose.material.icons.outlined.Face
import androidx.compose.material.icons.outlined.Fingerprint
import androidx.compose.material.icons.outlined.Forum
import androidx.compose.material.icons.outlined.Groups
import androidx.compose.material.icons.outlined.Handshake
import androidx.compose.material.icons.outlined.Handyman
import androidx.compose.material.icons.outlined.History
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.HowToReg
import androidx.compose.material.icons.outlined.Hub
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material.icons.outlined.Inventory
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Lan
import androidx.compose.material.icons.outlined.Leaderboard
import androidx.compose.material.icons.outlined.Link
import androidx.compose.material.icons.outlined.LocalOffer
import androidx.compose.material.icons.outlined.LocalShipping
import androidx.compose.material.icons.outlined.LocationOn
import androidx.compose.material.icons.outlined.ManageAccounts
import androidx.compose.material.icons.outlined.Map
import androidx.compose.material.icons.outlined.MyLocation
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.Payments
import androidx.compose.material.icons.outlined.PendingActions
import androidx.compose.material.icons.outlined.Percent
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.PersonAdd
import androidx.compose.material.icons.outlined.PersonOff
import androidx.compose.material.icons.outlined.PieChart
import androidx.compose.material.icons.outlined.Place
import androidx.compose.material.icons.outlined.Power
import androidx.compose.material.icons.outlined.Public
import androidx.compose.material.icons.outlined.Quiz
import androidx.compose.material.icons.outlined.Receipt
import androidx.compose.material.icons.outlined.RecentActors
import androidx.compose.material.icons.outlined.RequestQuote
import androidx.compose.material.icons.outlined.Route
import androidx.compose.material.icons.outlined.RssFeed
import androidx.compose.material.icons.outlined.SatelliteAlt
import androidx.compose.material.icons.outlined.Savings
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.Schema
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.Sell
import androidx.compose.material.icons.outlined.Settings
import androidx.compose.material.icons.outlined.SettingsEthernet
import androidx.compose.material.icons.outlined.SettingsSuggest
import androidx.compose.material.icons.outlined.Shield
import androidx.compose.material.icons.outlined.SmartToy
import androidx.compose.material.icons.outlined.Smartphone
import androidx.compose.material.icons.outlined.Speed
import androidx.compose.material.icons.outlined.Star
import androidx.compose.material.icons.outlined.Storage
import androidx.compose.material.icons.outlined.Straighten
import androidx.compose.material.icons.outlined.SupervisorAccount
import androidx.compose.material.icons.outlined.SwapHoriz
import androidx.compose.material.icons.outlined.SyncAlt
import androidx.compose.material.icons.outlined.Terminal
import androidx.compose.material.icons.outlined.Toll
import androidx.compose.material.icons.outlined.TravelExplore
import androidx.compose.material.icons.outlined.Tune
import androidx.compose.material.icons.outlined.Unarchive
import androidx.compose.material.icons.outlined.UploadFile
import androidx.compose.material.icons.outlined.VolunteerActivism
import androidx.compose.material.icons.outlined.Warehouse
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material.icons.outlined.Wifi
import androidx.compose.material.icons.outlined.WorkHistory
import androidx.compose.ui.graphics.vector.ImageVector

/**
 * Nama ikon Font Awesome dari menu web (`app/Support/WebMenu.php`) → ikon Material padanannya.
 * Awalan gaya ("fas", "fa-solid", "fa-brands", …) diabaikan; ikon merek memakai padanan umum.
 * Nama yang belum dipetakan jatuh ke [Icons.Outlined.Apps].
 */
fun faIcon(name: String): ImageVector {
    val key = name.trim().split(Regex("\\s+"))
        .lastOrNull { it.startsWith("fa-") && it !in StylePrefixes }
        ?.removePrefix("fa-")
        ?: return Icons.Outlined.Apps
    return FaMap[key] ?: Icons.Outlined.Apps
}

private val StylePrefixes = setOf("fa-solid", "fa-regular", "fa-light", "fa-brands", "fa-duotone", "fa-thin", "fa-fw")

private val FaMap: Map<String, ImageVector> = mapOf(
    // Arah & perpindahan
    "arrow-down" to Icons.Outlined.ArrowDownward,
    "arrow-up" to Icons.Outlined.ArrowUpward,
    "arrow-right-arrow-left" to Icons.Outlined.SwapHoriz,
    "right-left" to Icons.Outlined.SyncAlt,
    "circle-down" to Icons.Outlined.ArrowCircleDown,
    "circle-up" to Icons.Outlined.ArrowCircleUp,
    "cloud-arrow-down" to Icons.Outlined.CloudDownload,
    // Gudang & barang
    "box" to Icons.Outlined.Inventory2,
    "box-open" to Icons.Outlined.Unarchive,
    "boxes-packing" to Icons.Outlined.Inventory,
    "boxes-stacked" to Icons.Outlined.Inventory,
    "warehouse" to Icons.Outlined.Warehouse,
    "truck-arrow-right" to Icons.Outlined.LocalShipping,
    "truck-ramp-box" to Icons.Outlined.LocalShipping,
    "ruler" to Icons.Outlined.Straighten,
    // Keuangan
    "building-columns" to Icons.Outlined.AccountBalance,
    "coins" to Icons.Outlined.Toll,
    "credit-card" to Icons.Outlined.CreditCard,
    "file-invoice" to Icons.AutoMirrored.Outlined.ReceiptLong,
    "hand-holding-dollar" to Icons.Outlined.VolunteerActivism,
    "money-bill-transfer" to Icons.Outlined.CurrencyExchange,
    "money-bill-trend-up" to Icons.AutoMirrored.Outlined.TrendingUp,
    "money-bill-wave" to Icons.Outlined.Payments,
    "money-check-dollar" to Icons.Outlined.RequestQuote,
    "percent" to Icons.Outlined.Percent,
    "receipt" to Icons.Outlined.Receipt,
    "sack-dollar" to Icons.Outlined.Savings,
    "scale-balanced" to Icons.Outlined.Balance,
    "wallet" to Icons.Outlined.AccountBalanceWallet,
    "tag" to Icons.Outlined.Sell,
    "tags" to Icons.Outlined.LocalOffer,
    "gift" to Icons.Outlined.CardGiftcard,
    // Grafik & laporan
    "chart-bar" to Icons.Outlined.BarChart,
    "chart-column" to Icons.Outlined.Leaderboard,
    "chart-line" to Icons.AutoMirrored.Outlined.ShowChart,
    "chart-pie" to Icons.Outlined.PieChart,
    "gauge-high" to Icons.Outlined.Speed,
    // Dokumen & daftar
    "clipboard-check" to Icons.Outlined.AssignmentTurnedIn,
    "clipboard-list" to Icons.AutoMirrored.Outlined.Assignment,
    "file-circle-question" to Icons.Outlined.Quiz,
    "file-contract" to Icons.Outlined.Description,
    "file-import" to Icons.Outlined.UploadFile,
    "file-signature" to Icons.Outlined.Draw,
    "images" to Icons.Outlined.Collections,
    "inbox" to Icons.Outlined.Inbox,
    "list" to Icons.AutoMirrored.Outlined.List,
    "list-check" to Icons.Outlined.Checklist,
    "pen-to-square" to Icons.Outlined.EditNote,
    "magnifying-glass" to Icons.Outlined.Search,
    // Waktu & absensi
    "business-time" to Icons.Outlined.WorkHistory,
    "calendar-minus" to Icons.Outlined.EventBusy,
    "calendar-week" to Icons.Outlined.DateRange,
    "clock" to Icons.Outlined.Schedule,
    "clock-rotate-left" to Icons.Outlined.History,
    "hourglass-half" to Icons.Outlined.HourglassTop,
    "fingerprint" to Icons.Outlined.Fingerprint,
    "face-smile" to Icons.Outlined.Face,
    // Orang
    "user" to Icons.Outlined.Person,
    "users" to Icons.Outlined.Groups,
    "user-check" to Icons.Outlined.HowToReg,
    "user-clock" to Icons.Outlined.PendingActions,
    "user-gear" to Icons.Outlined.ManageAccounts,
    "user-lock" to Icons.Outlined.AdminPanelSettings,
    "user-pen" to Icons.Outlined.AssignmentInd,
    "user-plus" to Icons.Outlined.PersonAdd,
    "user-slash" to Icons.Outlined.PersonOff,
    "user-tag" to Icons.Outlined.RecentActors,
    "user-tie" to Icons.Outlined.SupervisorAccount,
    "id-badge" to Icons.Outlined.Badge,
    "handshake" to Icons.Outlined.Handshake,
    "handshake-angle" to Icons.Outlined.Diversity3,
    "building" to Icons.Outlined.Business,
    // Komunikasi
    "bell" to Icons.Outlined.Notifications,
    "bullhorn" to Icons.Outlined.Campaign,
    "comments" to Icons.Outlined.Forum,
    "paper-plane" to Icons.AutoMirrored.Outlined.Send,
    "whatsapp" to Icons.AutoMirrored.Outlined.Chat,
    "rss" to Icons.Outlined.RssFeed,
    "mobile-screen-button" to Icons.Outlined.Smartphone,
    // Jaringan & server
    "circle-nodes" to Icons.Outlined.Hub,
    "code-branch" to Icons.Outlined.AccountTree,
    "diagram-project" to Icons.Outlined.Schema,
    "sitemap" to Icons.Outlined.AccountTree,
    "database" to Icons.Outlined.Storage,
    "server" to Icons.Outlined.Dns,
    "ethernet" to Icons.Outlined.SettingsEthernet,
    "network-wired" to Icons.Outlined.Lan,
    "wifi" to Icons.Outlined.Wifi,
    "satellite-dish" to Icons.Outlined.SatelliteAlt,
    "globe" to Icons.Outlined.Public,
    "link" to Icons.Outlined.Link,
    "plug" to Icons.Outlined.Power,
    "terminal" to Icons.Outlined.Terminal,
    "robot" to Icons.Outlined.SmartToy,
    // Lokasi
    "location-crosshairs" to Icons.Outlined.MyLocation,
    "location-dot" to Icons.Outlined.LocationOn,
    "map" to Icons.Outlined.Map,
    "map-location-dot" to Icons.Outlined.TravelExplore,
    "map-marked-alt" to Icons.Outlined.Map,
    "map-marker-alt" to Icons.Outlined.Place,
    "route" to Icons.Outlined.Route,
    // Pengaturan & alat
    "gear" to Icons.Outlined.Settings,
    "gears" to Icons.Outlined.SettingsSuggest,
    "sliders" to Icons.Outlined.Tune,
    "screwdriver-wrench" to Icons.Outlined.Handyman,
    "wrench" to Icons.Outlined.Build,
    "paint-brush" to Icons.Outlined.Brush,
    "puzzle-piece" to Icons.Outlined.Extension,
    "shield-halved" to Icons.Outlined.Shield,
    "ticket" to Icons.Outlined.ConfirmationNumber,
    "triangle-exclamation" to Icons.Outlined.WarningAmber,
    // Umum
    "circle" to Icons.Outlined.Circle,
    "circle-check" to Icons.Outlined.CheckCircle,
    "star" to Icons.Outlined.Star,
)
