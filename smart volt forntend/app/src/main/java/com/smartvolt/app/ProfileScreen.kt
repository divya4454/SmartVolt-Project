package com.smartvolt.app

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import android.widget.Toast
import androidx.compose.ui.platform.LocalContext
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.github.jan.supabase.gotrue.auth
import io.github.jan.supabase.postgrest.from
import kotlinx.coroutines.launch
import kotlinx.serialization.Serializable

@Composable
fun ProfileScreen(onLogout: () -> Unit) {
    var viewState by remember { mutableStateOf("Profile") }
    var profile by remember { mutableStateOf<DashProfile?>(null) }
    var budget by remember { mutableStateOf<DashBudget?>(null) }
    var estCost by remember { mutableStateOf(0) }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var email by remember { mutableStateOf("") }

    fun loadData() {
        scope.launch {
            try {
                val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                email = user.email ?: ""
                profile = Supabase.client.from("profiles").select { filter { eq("id", user.id) } }.decodeSingleOrNull<DashProfile>()
                
                val apps = Supabase.client.from("user_appliances").select { filter { eq("user_id", user.id) } }.decodeList<Appliance>()
                val monthlyKwh = apps.sumOf { (it.power_watts * it.usage_hours_day * it.days_per_month) / 1000.0 }
                val tariff = profile?.tariff ?: 7.50
                estCost = (monthlyKwh * tariff).toInt() + 120
                
                val dbBudget = Supabase.client.from("budgets").select { filter { eq("user_id", user.id) } }.decodeSingleOrNull<DashBudget>()
                budget = dbBudget?.copy(amount_used = estCost) ?: DashBudget(amount_limit = 2500.0, amount_used = estCost)
            } catch (e: Exception) { e.printStackTrace() }
        }
    }

    LaunchedEffect(Unit) { loadData() }

    when (viewState) {
        "Profile" -> ProfileMainView(
            profile = profile,
            email = email,
            budgetLimit = budget?.amount_limit?.toInt() ?: 2500,
            onEditClick = { viewState = "Edit" },
            onTariffClick = { viewState = "Tariff" },
            onBudgetClick = { viewState = "Budget" },
            onHelpClick = { viewState = "Help" },
            onLogoutClick = {
                scope.launch {
                    try { Supabase.client.auth.signOut(); onLogout() } catch(e:Exception){ launch(kotlinx.coroutines.Dispatchers.Main) { Toast.makeText(context, "Error: ${e.message}", Toast.LENGTH_LONG).show() } }
                }
            }
        )
        "Edit" -> EditProfileView(
            profile = profile,
            email = email,
            onBack = { viewState = "Profile" },
            onSave = { name, phone, home ->
                scope.launch {
                    try {
                        val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                        Supabase.client.from("profiles").update({
                            set("full_name", name); set("phone_number", phone); set("home_type", home)
                        }) { filter { eq("id", user.id) } }
                        loadData()
                        viewState = "Profile"
                    } catch(e:Exception){ launch(kotlinx.coroutines.Dispatchers.Main) { Toast.makeText(context, "Error: ${e.message}", Toast.LENGTH_LONG).show() } }
                }
            }
        )
        "Tariff" -> EditTariffView(
            currentTariff = profile?.tariff ?: 7.50,
            onBack = { viewState = "Profile" },
            onSave = { newTariff ->
                scope.launch {
                    try {
                        val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                        Supabase.client.from("profiles").update({ set("tariff", newTariff) }) { filter { eq("id", user.id) } }
                        loadData()
                        viewState = "Profile"
                    } catch(e:Exception){ launch(kotlinx.coroutines.Dispatchers.Main) { Toast.makeText(context, "Error: ${e.message}", Toast.LENGTH_LONG).show() } }
                }
            }
        )
        "Budget" -> BudgetView(
            budget = budget,
            onBack = { viewState = "Profile" },
            onUpdateLimit = { newLimit ->
                scope.launch {
                    try {
                        val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                        val b = Supabase.client.from("budgets").select { filter { eq("user_id", user.id) } }.decodeSingleOrNull<DashBudget>()
                        if (b != null) {
                            Supabase.client.from("budgets").update({ set("amount_limit", newLimit) }) { filter { eq("user_id", user.id) } }
                        } else {
                            // Insert a new budget if none exists
                            // Note: requires creating a serializable class for inserting, or just raw JSON
                            val newB = DashBudget(amount_limit = newLimit.toDouble(), amount_used = 0)
                            // We can just use update if we assume the trigger or something else made it, but since we cant we just insert JSON
                            Supabase.client.from("budgets").insert(mapOf("user_id" to user.id, "month" to "Current", "year" to 2026, "amount_limit" to newLimit))
                        }
                        loadData()
                    } catch(e:Exception){ launch(kotlinx.coroutines.Dispatchers.Main) { Toast.makeText(context, "Error: ${e.message}", Toast.LENGTH_LONG).show() } }
                }
            }
        )
        "Help" -> HelpSupportView(onBack = { viewState = "Profile" })
    }
}

@Composable
fun ProfileMainView(profile: DashProfile?, email: String, budgetLimit: Int, onEditClick: () -> Unit, onTariffClick: () -> Unit, onBudgetClick: () -> Unit, onHelpClick: () -> Unit, onLogoutClick: () -> Unit) {
    val darkBlue = Color(0xFF001F3F)
    val textMuted = Color(0xFF6C7A89)
    val bg = Color(0xFFF4F7FA)

    Column(modifier = Modifier.fillMaxSize().background(bg).padding(20.dp).verticalScroll(rememberScrollState())) {
        Text("Profile", fontSize = 28.sp, fontWeight = FontWeight.Bold, color = darkBlue, modifier = Modifier.padding(bottom = 16.dp))

        // User Card
        Card(modifier = Modifier.fillMaxWidth().padding(bottom = 32.dp), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Row(modifier = Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(modifier = Modifier.size(60.dp).background(darkBlue, CircleShape), contentAlignment = Alignment.Center) {
                    val initials = profile?.full_name?.split(" ")?.mapNotNull { it.firstOrNull() }?.joinToString("")?.take(2)?.uppercase() ?: "U"
                    Text(initials, color = Color.White, fontSize = 20.sp, fontWeight = FontWeight.Bold)
                }
                Spacer(modifier = Modifier.width(16.dp))
                Column {
                    Text(profile?.full_name ?: "Loading...", fontSize = 18.sp, fontWeight = FontWeight.Bold, color = darkBlue)
                    Text(if (email.isEmpty()) "loading@email.com" else email, fontSize = 13.sp, color = textMuted)
                    Box(modifier = Modifier.padding(top = 6.dp).background(Color(0xFFE0E7FF), RoundedCornerShape(12.dp)).padding(horizontal = 12.dp, vertical = 4.dp)) {
                        Text(profile?.home_type ?: "Apartment", color = Color(0xFF4F46E5), fontSize = 12.sp, fontWeight = FontWeight.Bold)
                    }
                }
            }
        }

        Text("SETTINGS", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = textMuted, modifier = Modifier.padding(bottom = 8.dp))
        Card(modifier = Modifier.fillMaxWidth().padding(bottom = 24.dp), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Column {
                SettingsRow("👤", "Edit Profile", onClick = onEditClick)
                Divider(color = Color(0xFFF3F4F6))
                SettingsRow("⚡", "Electricity Tariff", value = "₹${"%.2f".format(profile?.tariff ?: 7.50)}/kWh", onClick = onTariffClick)
                Divider(color = Color(0xFFF3F4F6))
                SettingsRow("💰", "Energy Budget", value = "₹${budgetLimit}", onClick = onBudgetClick)
                Divider(color = Color(0xFFF3F4F6))
                SettingsRow("❓", "Help & Support", onClick = onHelpClick)
            }
        }

        Text("ACCOUNT", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = textMuted, modifier = Modifier.padding(bottom = 8.dp))
        Card(modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            SettingsRow("🚪", "Logout", isDestructive = true, onClick = onLogoutClick)
        }
        
        Spacer(modifier = Modifier.height(100.dp))
    }
}

@Composable
fun SettingsRow(icon: String, title: String, value: String? = null, isDestructive: Boolean = false, onClick: () -> Unit) {
    Row(modifier = Modifier.fillMaxWidth().clickable { onClick() }.padding(16.dp), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Box(modifier = Modifier.size(36.dp).background(if(isDestructive) Color(0xFFFEE2E2) else Color(0xFFF8FAFC), CircleShape), contentAlignment = Alignment.Center) {
                Text(icon, fontSize = 16.sp)
            }
            Spacer(modifier = Modifier.width(16.dp))
            Text(title, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = if(isDestructive) Color(0xFFEF4444) else Color(0xFF001F3F))
        }
        Row(verticalAlignment = Alignment.CenterVertically) {
            if (value != null) {
                Text(value, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F), modifier = Modifier.padding(end = 8.dp))
            }
            if (!isDestructive) Text("›", fontSize = 20.sp, color = Color(0xFF9CA3AF))
        }
    }
}

// ... [EditProfileView, EditTariffView, BudgetView and BudgetRow remain identical]
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun EditProfileView(profile: DashProfile?, email: String, onBack: () -> Unit, onSave: (String, String, String) -> Unit) {
    var name by remember { mutableStateOf(profile?.full_name ?: "") }
    var phone by remember { mutableStateOf(profile?.phone_number ?: "") }
    var home by remember { mutableStateOf(profile?.home_type ?: "Apartment") }

    Column(modifier = Modifier.fillMaxSize().background(Color(0xFFF4F7FA)).padding(20.dp).verticalScroll(rememberScrollState())) {
        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 24.dp)) {
            Box(modifier = Modifier.size(36.dp).background(Color.White, CircleShape).clickable { onBack() }, contentAlignment = Alignment.Center) { Text("❮", fontWeight = FontWeight.Bold) }
            Spacer(modifier = Modifier.width(16.dp))
            Text("Edit Profile", fontSize = 22.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
        }
        OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Full Name") }, modifier = Modifier.fillMaxWidth().padding(bottom = 16.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))
        OutlinedTextField(value = email, onValueChange = {}, label = { Text("Email") }, enabled = false, modifier = Modifier.fillMaxWidth().padding(bottom = 16.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color(0xFFF8FAFC)))
        OutlinedTextField(value = phone, onValueChange = { phone = it }, label = { Text("Phone Number") }, modifier = Modifier.fillMaxWidth().padding(bottom = 16.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))
        OutlinedTextField(value = home, onValueChange = { home = it }, label = { Text("Home Type") }, modifier = Modifier.fillMaxWidth().padding(bottom = 32.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))
        Button(onClick = { onSave(name, phone, home) }, modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(16.dp), colors = ButtonDefaults.buttonColors(containerColor = BrandGreen)) { Text("Save Changes", fontSize = 16.sp, fontWeight = FontWeight.Bold) }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun EditTariffView(currentTariff: Double, onBack: () -> Unit, onSave: (Double) -> Unit) {
    var tariffStr by remember { mutableStateOf(currentTariff.toString()) }

    Column(modifier = Modifier.fillMaxSize().background(Color(0xFFF4F7FA)).padding(20.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 24.dp)) {
            Box(modifier = Modifier.size(36.dp).background(Color.White, CircleShape).clickable { onBack() }, contentAlignment = Alignment.Center) { Text("❮", fontWeight = FontWeight.Bold) }
            Spacer(modifier = Modifier.width(16.dp))
            Text("Electricity Tariff", fontSize = 22.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
        }
        Text("Update your per-unit electricity rate to get accurate bill estimates.", fontSize = 14.sp, color = Color(0xFF6C7A89), modifier = Modifier.padding(bottom = 24.dp))
        OutlinedTextField(value = tariffStr, onValueChange = { tariffStr = it }, label = { Text("Tariff Rate (per kWh)") }, leadingIcon = { Text("₹", fontWeight = FontWeight.Bold, color = Color(0xFF6C7A89), modifier = Modifier.padding(start = 8.dp)) }, modifier = Modifier.fillMaxWidth().padding(bottom = 32.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))
        Button(onClick = { tariffStr.toDoubleOrNull()?.let { onSave(it) } }, modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(16.dp), colors = ButtonDefaults.buttonColors(containerColor = BrandGreen)) { Text("Update Tariff", fontSize = 16.sp, fontWeight = FontWeight.Bold) }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun BudgetView(budget: DashBudget?, onBack: () -> Unit, onUpdateLimit: (Int) -> Unit) {
    var showDialog by remember { mutableStateOf(false) }
    var newLimitStr by remember { mutableStateOf("") }
    
    val limit = budget?.amount_limit?.toInt() ?: 2500
    val used = budget?.amount_used ?: 0
    val pct = if(limit > 0) ((used.toFloat() / limit) * 100).toInt() else 0
    val rem = maxOf(0, limit - used)
    
    val badgeColor = if(pct > 90) Color(0xFFEF4444) else if(pct > 70) Color(0xFFF59E0B) else BrandGreen
    val badgeBg = badgeColor.copy(alpha = 0.1f)

    if (showDialog) {
        AlertDialog(
            onDismissRequest = { showDialog = false },
            title = { Text("Edit Budget Limit") },
            text = { OutlinedTextField(value = newLimitStr, onValueChange = { newLimitStr = it }, label = { Text("Amount (₹)") }, singleLine = true) },
            confirmButton = { TextButton(onClick = { newLimitStr.toIntOrNull()?.let { onUpdateLimit(it) }; showDialog = false }) { Text("Save") } },
            dismissButton = { TextButton(onClick = { showDialog = false }) { Text("Cancel") } }
        )
    }

    Column(modifier = Modifier.fillMaxSize().background(Color(0xFFF4F7FA)).padding(20.dp).verticalScroll(rememberScrollState())) {
        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 24.dp)) {
            Box(modifier = Modifier.size(36.dp).background(Color.White, CircleShape).clickable { onBack() }, contentAlignment = Alignment.Center) { Text("❮", fontWeight = FontWeight.Bold) }
            Spacer(modifier = Modifier.width(16.dp))
            Text("Energy Budget", fontSize = 22.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
        }

        Card(modifier = Modifier.fillMaxWidth().padding(bottom = 24.dp), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Column(modifier = Modifier.fillMaxWidth().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                Box(modifier = Modifier.size(200.dp), contentAlignment = Alignment.Center) {
                    Canvas(modifier = Modifier.fillMaxSize()) {
                        drawArc(color = Color(0xFFF3F4F6), startAngle = 135f, sweepAngle = 270f, useCenter = false, style = Stroke(width = 40f, cap = StrokeCap.Round))
                        drawArc(color = badgeColor, startAngle = 135f, sweepAngle = (minOf(pct, 100) / 100f) * 270f, useCenter = false, style = Stroke(width = 40f, cap = StrokeCap.Round))
                    }
                    Column(horizontalAlignment = Alignment.CenterHorizontally) {
                        Text("₹$used", fontSize = 32.sp, fontWeight = FontWeight.ExtraBold, color = Color(0xFF001F3F))
                        Text("of ₹$limit", fontSize = 14.sp, color = Color(0xFF6C7A89))
                    }
                }
                Spacer(modifier = Modifier.height(16.dp))
                Box(modifier = Modifier.background(badgeBg, RoundedCornerShape(12.dp)).padding(horizontal = 12.dp, vertical = 6.dp)) {
                    Text("$pct% of budget", color = badgeColor, fontSize = 12.sp, fontWeight = FontWeight.Bold)
                }
            }
        }

        BudgetRow("Monthly limit", "₹$limit")
        BudgetRow("Estimated bill", "₹$used")
        BudgetRow("Remaining budget", "₹$rem", valueColor = BrandGreen)

        Spacer(modifier = Modifier.height(24.dp))
        Button(onClick = { newLimitStr = limit.toString(); showDialog = true }, modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(16.dp), colors = ButtonDefaults.buttonColors(containerColor = BrandGreen)) {
            Text("Edit Budget Limit", fontSize = 16.sp, fontWeight = FontWeight.Bold)
        }
        Spacer(modifier = Modifier.height(100.dp))
    }
}

@Composable
fun BudgetRow(label: String, value: String, valueColor: Color = Color(0xFF001F3F)) {
    Card(modifier = Modifier.fillMaxWidth().padding(bottom = 12.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
        Row(modifier = Modifier.fillMaxWidth().padding(16.dp), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            Text(label, color = Color(0xFF6C7A89), fontSize = 14.sp)
            Text(value, color = valueColor, fontSize = 16.sp, fontWeight = FontWeight.Bold)
        }
    }
}

@Composable
fun HelpSupportView(onBack: () -> Unit) {
    val context = LocalContext.current
    
    Column(modifier = Modifier.fillMaxSize().background(Color(0xFFF4F7FA)).padding(20.dp).verticalScroll(rememberScrollState())) {
        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 24.dp)) {
            Box(modifier = Modifier.size(36.dp).background(Color.White, CircleShape).clickable { onBack() }, contentAlignment = Alignment.Center) { Text("❮", fontWeight = FontWeight.Bold) }
            Spacer(modifier = Modifier.width(16.dp))
            Text("Help & Support", fontSize = 22.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
        }
        
        Text("Need help? Check our frequently asked questions or contact support.", fontSize = 14.sp, color = Color(0xFF6C7A89), modifier = Modifier.padding(bottom = 24.dp))

        Card(modifier = Modifier.fillMaxWidth().padding(bottom = 32.dp), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Column(modifier = Modifier.padding(20.dp)) {
                Text("Quick Tips", fontSize = 16.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F), modifier = Modifier.padding(bottom = 12.dp))
                
                val points = listOf(
                    "1. Add Appliances: Go to the Appliances tab to list everything running in your home.",
                    "2. Track Usage: Enter accurate Watts and daily usage hours for better estimates.",
                    "3. Set Tariff: Make sure your per-unit rate matches your actual electricity provider's rate.",
                    "4. Set Budget: Choose a monthly spending limit to receive alerts when you get close.",
                    "5. View Analytics: Check the Analytics tab for a detailed breakdown of which appliance costs the most.",
                    "6. Real-time Status: Toggle appliances ON/OFF to see your live estimated daily cost update.",
                    "7. Profile Details: Keep your home type and email updated so we can send energy-saving reports."
                )
                
                points.forEach { point ->
                    Text(point, fontSize = 13.sp, color = Color(0xFF6C7A89), modifier = Modifier.padding(bottom = 8.dp), lineHeight = 20.sp)
                }
            }
        }

        Button(
            onClick = {
                val intent = Intent(Intent.ACTION_SENDTO).apply {
                    data = Uri.parse("mailto:support@smartvolt.com")
                    putExtra(Intent.EXTRA_SUBJECT, "Need Help with SmartVolt")
                }
                context.startActivity(intent)
            },
            modifier = Modifier.fillMaxWidth().height(52.dp),
            shape = RoundedCornerShape(16.dp),
            colors = ButtonDefaults.buttonColors(containerColor = BrandGreen)
        ) {
            Text("Contact Support via Email", fontSize = 16.sp, fontWeight = FontWeight.Bold)
        }
        
        Spacer(modifier = Modifier.height(100.dp))
    }
}

