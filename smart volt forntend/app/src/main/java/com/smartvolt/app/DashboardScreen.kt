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
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.github.jan.supabase.gotrue.auth
import io.github.jan.supabase.postgrest.from
import kotlinx.coroutines.launch
import kotlinx.serialization.Serializable
import java.util.Calendar
import android.widget.Toast
import androidx.compose.ui.platform.LocalContext

@Serializable
data class DashAppliance(
    val power_watts: Int = 0,
    val usage_hours_day: Double = 0.0,
    val days_per_month: Int = 30,
    val is_on: Boolean = false
)

@Serializable
data class DashProfile(val tariff: Double = 7.50, val full_name: String = "", val home_type: String = "Apartment", val phone_number: String = "")

@Serializable
data class DashBudget(val amount_limit: Double = 0.0, val amount_used: Int = 0)

@Composable
fun DashboardScreen(onViewBill: () -> Unit = {}) {
    var userName by remember { mutableStateOf("User") }
    var estimatedBill by remember { mutableStateOf(0.0) }
    var totalMonthlyKwh by remember { mutableStateOf(0.0) }
    var currentKwh by remember { mutableStateOf(0.0) }
    var dailyKwh by remember { mutableStateOf(0.0) }
    var budgetLimit by remember { mutableStateOf(0.0) }
    var runningCount by remember { mutableStateOf(0) }
    var applianceCount by remember { mutableStateOf(0) }
    var isLoading by remember { mutableStateOf(true) }
    var showBudgetDialog by remember { mutableStateOf(false) }
    var newBudgetStr by remember { mutableStateOf("") }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current

    val cal = Calendar.getInstance()
    val monthName = arrayOf("January","February","March","April","May","June","July","August","September","October","November","December")[cal.get(Calendar.MONTH)]
    val greeting = when(cal.get(Calendar.HOUR_OF_DAY)) { in 0..11 -> "Good Morning,"; in 12..16 -> "Good Afternoon,"; else -> "Good Evening," }
    val hoursElapsed = cal.get(Calendar.HOUR_OF_DAY) + cal.get(Calendar.MINUTE) / 60.0

    LaunchedEffect(Unit) {
        scope.launch {
            try {
                val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                val metaName = user.userMetadata?.get("full_name")?.toString()?.replace("\"", "") ?: "User"
                userName = metaName.split(" ")[0]

                // Fetch appliances
                val apps = Supabase.client.from("user_appliances")
                    .select { filter { eq("user_id", user.id) } }
                    .decodeList<DashAppliance>()

                applianceCount = apps.size
                runningCount = apps.count { it.is_on }

                totalMonthlyKwh = apps.sumOf { (it.power_watts * it.usage_hours_day * it.days_per_month) / 1000.0 }
                dailyKwh = apps.sumOf { (it.power_watts * it.usage_hours_day) / 1000.0 }
                currentKwh = apps.filter { it.is_on }.sumOf { (it.power_watts * minOf(it.usage_hours_day, hoursElapsed)) / 1000.0 }

                // Fetch tariff
                val prof = Supabase.client.from("profiles")
                    .select { filter { eq("id", user.id) } }
                    .decodeSingleOrNull<DashProfile>()
                val tariff = prof?.tariff ?: 7.50

                estimatedBill = totalMonthlyKwh * tariff

                // Fetch budget
                val bud = Supabase.client.from("budgets")
                    .select { filter { eq("user_id", user.id) } }
                    .decodeSingleOrNull<DashBudget>()
                budgetLimit = bud?.amount_limit ?: 0.0

            } catch (e: Exception) { e.printStackTrace(); launch(kotlinx.coroutines.Dispatchers.Main) { Toast.makeText(context, "Error: ${e.message}", Toast.LENGTH_LONG).show() }; showBudgetDialog = false }
            isLoading = false
        }
    }

    val bgColor = Color(0xFFF4F7FA)
    val darkCard = Color(0xFF0B1521)
    val textMuted = Color(0xFF6C7A89)
    val pct = if (budgetLimit > 0) (estimatedBill / budgetLimit).coerceIn(0.0, 1.0) else 0.0
    val remaining = (budgetLimit - estimatedBill).coerceAtLeast(0.0)

    Column(modifier = Modifier.fillMaxSize().background(bgColor).padding(20.dp).verticalScroll(rememberScrollState())) {
        // Header
        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            Column {
                Text(greeting, color = textMuted, fontSize = 14.sp)
                Text(if (isLoading) "Loading..." else userName, color = Color(0xFF001F3F), fontSize = 24.sp, fontWeight = FontWeight.Bold)
            }
            Box(modifier = Modifier.size(40.dp).background(darkCard, CircleShape), contentAlignment = Alignment.Center) {
                Text(userName.take(1).uppercase(), color = Color.White, fontWeight = FontWeight.Bold)
            }
        }

        Spacer(modifier = Modifier.height(24.dp))

        // Main Bill Card
        Card(modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = darkCard)) {
            Column(modifier = Modifier.padding(20.dp)) {
                Text("Estimated bill · $monthName", color = Color.Gray, fontSize = 14.sp)
                Spacer(modifier = Modifier.height(8.dp))
                Text(if (isLoading) "Calculating..." else "₹${estimatedBill.toInt()}", color = Color.White, fontSize = 36.sp, fontWeight = FontWeight.Bold)
                Spacer(modifier = Modifier.height(4.dp))
                Text("${totalMonthlyKwh.toInt()} kWh · $applianceCount appliances", color = Color.Gray, fontSize = 12.sp)
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        // Usage Grid
        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(16.dp)) {
            Card(modifier = Modifier.weight(1f), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
                Column(modifier = Modifier.padding(16.dp)) {
                    Box(modifier = Modifier.size(32.dp).background(Color(0xFFEFF6FF), CircleShape), contentAlignment = Alignment.Center) { Text("⚡") }
                    Spacer(modifier = Modifier.height(8.dp))
                    Text("Current usage", color = textMuted, fontSize = 12.sp)
                    Text("${String.format("%.1f", currentKwh)} kWh", color = Color(0xFF001F3F), fontSize = 22.sp, fontWeight = FontWeight.Bold)
                    Text("Today, so far", color = textMuted, fontSize = 12.sp)
                }
            }
            Card(modifier = Modifier.weight(1f), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
                Column(modifier = Modifier.padding(16.dp)) {
                    Box(modifier = Modifier.size(32.dp).background(Color(0xFFECFDF5), CircleShape), contentAlignment = Alignment.Center) { Text("📊") }
                    Spacer(modifier = Modifier.height(8.dp))
                    Text("Projected today", color = textMuted, fontSize = 12.sp)
                    Text("${String.format("%.1f", dailyKwh)} kWh", color = Color(0xFF001F3F), fontSize = 22.sp, fontWeight = FontWeight.Bold)
                    Text("$runningCount appliances ON", color = BrandGreen, fontSize = 12.sp)
                }
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        // Budget Card
        Card(modifier = Modifier.fillMaxWidth().clickable { showBudgetDialog = true }, shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Column(modifier = Modifier.padding(20.dp)) {
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                    Text("Monthly budget", fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
                    if (pct >= 0.8 && budgetLimit > 0) {
                        Box(modifier = Modifier.background(Color(0xFFF59E0B).copy(alpha = 0.15f), RoundedCornerShape(12.dp)).padding(horizontal = 8.dp, vertical = 4.dp)) {
                            Text("Near Limit", color = Color(0xFFF59E0B), fontSize = 12.sp, fontWeight = FontWeight.Bold)
                        }
                    }
                }
                Spacer(modifier = Modifier.height(12.dp))
                if (budgetLimit > 0) {
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.Bottom) {
                        Text("₹${budgetLimit.toInt()}", fontSize = 24.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
                        Text("${(pct * 100).toInt()}% used", fontSize = 12.sp, color = textMuted)
                    }
                    Spacer(modifier = Modifier.height(8.dp))
                    Box(modifier = Modifier.fillMaxWidth().height(6.dp).background(Color(0xFFF3F4F6), RoundedCornerShape(3.dp))) {
                        Box(modifier = Modifier.fillMaxWidth(pct.toFloat()).height(6.dp).background(Color(0xFFF59E0B), RoundedCornerShape(3.dp)))
                    }
                    Spacer(modifier = Modifier.height(8.dp))
                    Text("₹${remaining.toInt()} remaining this month", fontSize = 12.sp, color = textMuted)
                } else {
                    Text("No budget set", color = textMuted, fontSize = 16.sp)
                    Spacer(modifier = Modifier.height(4.dp))
                    Text("Tap here to set your monthly budget", fontSize = 12.sp, color = textMuted)
                }
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        Card(modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color(0xFFEEFDF4))) {
            Row(modifier = Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(modifier = Modifier.size(40.dp).background(Color.White, CircleShape), contentAlignment = Alignment.Center) { Text("🍃") }
                Spacer(modifier = Modifier.width(12.dp))
                Column(modifier = Modifier.weight(1f)) {
                    Text("Saving tip", fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
                    Text("Turn off standby appliances to save up to 8% energy.", fontSize = 12.sp, color = textMuted)
                }
                Text("❯", color = BrandGreen, fontWeight = FontWeight.Bold)
            }
        }

        Spacer(modifier = Modifier.height(100.dp))
    }
    if (showBudgetDialog) {
        AlertDialog(
            onDismissRequest = { showBudgetDialog = false },
            title = { Text("Set Monthly Budget") },
            text = {
                OutlinedTextField(
                    value = newBudgetStr,
                    onValueChange = { newBudgetStr = it },
                    label = { Text("Amount limit") }
                )
            },
            confirmButton = {
                TextButton(onClick = {
                    val limit = newBudgetStr.toDoubleOrNull()
                    if (limit != null) {
                        scope.launch {
                            try {
                                val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                                val b = Supabase.client.from("budgets").select { filter { eq("user_id", user.id) } }.decodeSingleOrNull<DashBudget>()
                                if (b != null) {
                                    Supabase.client.from("budgets").update({ set("amount_limit", limit) }) { filter { eq("user_id", user.id) } }
                                } else {
                                    val newB = DashBudget(amount_limit = limit, amount_used = 0)
                                    Supabase.client.from("budgets").insert(mapOf("user_id" to user.id, "month" to "Current", "year" to 2026, "amount_limit" to limit))
                                }
                                budgetLimit = limit
                                showBudgetDialog = false
                            } catch (e: Exception) { e.printStackTrace(); launch(kotlinx.coroutines.Dispatchers.Main) { Toast.makeText(context, "Error: ${e.message}", Toast.LENGTH_LONG).show() }; showBudgetDialog = false }
                        }
                    }
                }) { Text("Save") }
            },
            dismissButton = {
                TextButton(onClick = { showBudgetDialog = false }) { Text("Cancel") }
            }
        )
    }
}

