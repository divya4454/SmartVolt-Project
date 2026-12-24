package com.smartvolt.app

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.github.jan.supabase.gotrue.auth
import io.github.jan.supabase.postgrest.from
import kotlinx.coroutines.launch
import kotlinx.serialization.Serializable
import java.util.Calendar

@Serializable
data class BillAppliance(
    val name: String = "",
    val power_watts: Int = 0,
    val usage_hours_day: Double = 0.0,
    val days_per_month: Int = 30
)

@Serializable
data class BillProfile(val tariff: Double = 7.50)

@Composable
fun MonthlyBillScreen(onBack: () -> Unit) {
    val scope = rememberCoroutineScope()
    var appliances by remember { mutableStateOf<List<BillAppliance>>(emptyList()) }
    var tariff by remember { mutableStateOf(7.50) }
    var isLoading by remember { mutableStateOf(true) }

    val FIXED_CHARGE = 120.0
    val monthName = arrayOf("January","February","March","April","May","June","July","August","September","October","November","December")[Calendar.getInstance().get(Calendar.MONTH)]

    val totalKwh = appliances.sumOf { (it.power_watts * it.usage_hours_day * it.days_per_month) / 1000.0 }
    val energyCharges = totalKwh * tariff
    val estimatedTotal = energyCharges + FIXED_CHARGE

    LaunchedEffect(Unit) {
        scope.launch {
            try {
                val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                appliances = Supabase.client.from("user_appliances")
                    .select { filter { eq("user_id", user.id) } }
                    .decodeList<BillAppliance>()
                val prof = Supabase.client.from("profiles")
                    .select { filter { eq("id", user.id) } }
                    .decodeSingleOrNull<BillProfile>()
                tariff = prof?.tariff ?: 7.50
            } catch (e: Exception) { e.printStackTrace() }
            isLoading = false
        }
    }

    val bgColor = Color(0xFFF4F7FA)
    val darkCard = Color(0xFF0B1521)
    val textMuted = Color(0xFF6C7A89)
    val darkBlue = Color(0xFF001F3F)

    Column(modifier = Modifier.fillMaxSize().background(bgColor).padding(20.dp).verticalScroll(rememberScrollState())) {
        // Header
        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 24.dp)) {
            Box(modifier = Modifier.size(36.dp).background(Color.White, CircleShape).clickable { onBack() }, contentAlignment = Alignment.Center) {
                Text("❮", fontWeight = FontWeight.Bold, fontSize = 16.sp)
            }
            Spacer(modifier = Modifier.width(16.dp))
            Column {
                Text("Monthly Bill", fontSize = 22.sp, fontWeight = FontWeight.Bold, color = darkBlue)
                Text("Estimate for $monthName", fontSize = 13.sp, color = textMuted)
            }
        }

        // Dark summary card
        Card(modifier = Modifier.fillMaxWidth().padding(bottom = 24.dp), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = darkCard)) {
            Column(modifier = Modifier.padding(20.dp)) {
                Text("Estimated electricity bill for $monthName", color = Color.Gray, fontSize = 13.sp)
                Spacer(modifier = Modifier.height(8.dp))
                Text(if (isLoading) "Calculating..." else "₹${estimatedTotal.toInt()}", color = Color.White, fontSize = 42.sp, fontWeight = FontWeight.ExtraBold)
                Spacer(modifier = Modifier.height(16.dp))
                Box(modifier = Modifier.background(Color(0xFFEF4444).copy(alpha = 0.2f), RoundedCornerShape(8.dp)).padding(horizontal = 12.dp, vertical = 6.dp)) {
                    Text("↗ Based on your ${appliances.size} appliance(s)", color = Color(0xFFEF4444), fontSize = 13.sp, fontWeight = FontWeight.Bold)
                }
            }
        }

        // Breakdown card
        Card(modifier = Modifier.fillMaxWidth().padding(bottom = 24.dp), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Column {
                BillRow("Current consumption", "${totalKwh.toFixed1()} kWh", textMuted)
                Divider(color = Color(0xFFF3F4F6))
                BillRow("Estimated monthly units", "${totalKwh.toInt()} units", textMuted)
                Divider(color = Color(0xFFF3F4F6))
                BillRow("Electricity tariff", "₹${"%.2f".format(tariff)}/kWh", textMuted, valueColor = BrandGreen)
                Divider(color = Color(0xFFF3F4F6))
                BillRow("Energy charges", "₹${energyCharges.toInt()}", textMuted)
                Divider(color = Color(0xFFF3F4F6))
                BillRow("Fixed charges", "₹${FIXED_CHARGE.toInt()}", textMuted)
                Divider(color = Color(0xFFF3F4F6))
                BillRow("Estimated total", "₹${estimatedTotal.toInt()}", darkBlue, isBold = true, valueColor = darkBlue)
            }
        }

        // Appliance breakdown
        Text("Appliance-wise breakdown", fontSize = 16.sp, fontWeight = FontWeight.Bold, color = darkBlue, modifier = Modifier.padding(bottom = 12.dp))

        if (isLoading) {
            Box(modifier = Modifier.fillMaxWidth().padding(32.dp), contentAlignment = Alignment.Center) { CircularProgressIndicator(color = BrandGreen) }
        } else if (appliances.isEmpty()) {
            Card(modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
                Text("No appliances added yet.", modifier = Modifier.padding(20.dp), color = textMuted)
            }
        } else {
            appliances.forEach { app ->
                val kwh = (app.power_watts * app.usage_hours_day * app.days_per_month) / 1000.0
                val cost = kwh * tariff
                Card(modifier = Modifier.fillMaxWidth().padding(bottom = 10.dp), shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
                    Row(modifier = Modifier.fillMaxWidth().padding(16.dp), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                        Column {
                            Text(app.name, fontWeight = FontWeight.Bold, color = darkBlue)
                            Text("${app.power_watts}W · ${app.usage_hours_day} hrs/day · ${app.days_per_month} days", fontSize = 12.sp, color = textMuted)
                        }
                        Column(horizontalAlignment = Alignment.End) {
                            Text("₹${cost.toInt()}", fontWeight = FontWeight.Bold, color = darkBlue)
                            Text("${kwh.toFixed1()} kWh", fontSize = 12.sp, color = textMuted)
                        }
                    }
                }
            }
        }

        Spacer(modifier = Modifier.height(40.dp))
    }
}

@Composable
fun BillRow(label: String, value: String, labelColor: Color, isBold: Boolean = false, valueColor: Color = Color(0xFF001F3F)) {
    Row(modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 16.dp), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
        Text(label, color = labelColor, fontSize = 14.sp, fontWeight = if (isBold) FontWeight.Bold else FontWeight.Normal)
        Text(value, color = valueColor, fontSize = 14.sp, fontWeight = if (isBold) FontWeight.ExtraBold else FontWeight.SemiBold)
    }
}

fun Double.toFixed1(): String = "%.1f".format(this)
