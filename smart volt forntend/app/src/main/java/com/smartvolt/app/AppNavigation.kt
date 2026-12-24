package com.smartvolt.app

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

@Composable
fun MainAppScreen(onLogout: () -> Unit) {
    var currentTab by remember { mutableStateOf("Home") }

    Box(modifier = Modifier.fillMaxSize()) {
        when (currentTab) {
            "Home" -> DashboardScreen()
            "Analytics" -> AnalyticsScreen()
            "MonthlyBill" -> MonthlyBillScreen(onBack = { currentTab = "Dashboard" })
            "Appliances" -> AppliancesScreen()
            "Profile" -> ProfileScreen(onLogout = onLogout)
            else -> Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { Text(currentTab) }
        }

        // Bottom Navigation (Savings removed!)
        Row(
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .fillMaxWidth()
                .background(Color.White)
                .padding(vertical = 12.dp),
            horizontalArrangement = Arrangement.SpaceEvenly
        ) {
            BottomNavItem("🏠", "Home", currentTab == "Home") { currentTab = "Home" }
            BottomNavItem("🔌", "Appliances", currentTab == "Appliances") { currentTab = "Appliances" }
            BottomNavItem("📊", "Analytics", currentTab == "Analytics") { currentTab = "Analytics" }
            BottomNavItem("👤", "Profile", currentTab == "Profile") { currentTab = "Profile" }
        }
    }
}

@Composable
fun BottomNavItem(icon: String, label: String, isActive: Boolean, onClick: () -> Unit) {
    val color = if (isActive) BrandGreen else Color.Gray
    Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.clickable { onClick() }) {
        Text(icon, fontSize = 20.sp)
        Text(label, color = color, fontSize = 12.sp)
    }
}

