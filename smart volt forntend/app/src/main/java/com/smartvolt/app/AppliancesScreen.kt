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

@Serializable
data class Appliance(
    val id: String = "",
    val user_id: String = "",
    val name: String = "",
    val category: String = "Other",
    val power_watts: Int = 0,
    val usage_hours_day: Double = 0.0,
    val days_per_month: Int = 30,
    val is_on: Boolean = false
)

val CATEGORY_ICONS = mapOf(
    "Air Conditioning" to "❄️",
    "Refrigeration" to "🧊",
    "Heating" to "🚿",
    "Lighting" to "💡",
    "Entertainment" to "📺",
    "Kitchen" to "🍽️",
    "Laundry" to "🫙",
    "Other" to "🔌"
)
val ALL_ICONS = listOf("❄️","🧊","🚿","📺","💨","💡","🍽️","🖥️","🔌","🫙")

@Composable
fun AppliancesScreen() {
    var viewState by remember { mutableStateOf("List") }
    var editingId by remember { mutableStateOf<String?>(null) }
    var appliances by remember { mutableStateOf<List<Appliance>>(emptyList()) }
    var tariff by remember { mutableStateOf(7.50) }
    val scope = rememberCoroutineScope()

    fun refresh() {
        scope.launch {
            try {
                val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                appliances = Supabase.client.from("user_appliances")
                    .select { filter { eq("user_id", user.id) } }
                    .decodeList<Appliance>()
                val prof = Supabase.client.from("profiles")
                    .select { filter { eq("id", user.id) } }
                    .decodeSingleOrNull<DashProfile>()
                tariff = prof?.tariff ?: 7.50
            } catch (e: Exception) { e.printStackTrace() }
        }
    }

    LaunchedEffect(Unit) { refresh() }

    when (viewState) {
        "List" -> AppliancesList(
            appliances = appliances,
            tariff = tariff,
            onAddClick = { editingId = null; viewState = "Form" },
            onEditClick = { id -> editingId = id; viewState = "Form" },
            onToggle = { id, val_ ->
                scope.launch {
                    Supabase.client.from("user_appliances").update({ set("is_on", val_) }) { filter { eq("id", id) } }
                    refresh()
                }
            }
        )
        "Form" -> ApplianceForm(
            appliance = appliances.find { it.id == editingId },
            tariff = tariff,
            onBack = { viewState = "List"; refresh() },
            onSave = { viewState = "List"; refresh() },
            onDelete = { viewState = "List"; refresh() }
        )
    }
}

@Composable
fun AppliancesList(
    appliances: List<Appliance>,
    tariff: Double,
    onAddClick: () -> Unit,
    onEditClick: (String) -> Unit,
    onToggle: (String, Boolean) -> Unit
) {
    val bgColor = Color(0xFFF4F7FA)
    val totalKwh = appliances.sumOf { (it.power_watts * it.usage_hours_day * it.days_per_month) / 1000.0 }
    val totalCost = totalKwh * tariff
    val running = appliances.count { it.is_on }

    Column(modifier = Modifier.fillMaxSize().background(bgColor).padding(20.dp).verticalScroll(rememberScrollState())) {
        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            Column {
                Text("Appliances", fontSize = 24.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
                Text("${appliances.size} devices · $running running", fontSize = 13.sp, color = Color(0xFF6C7A89))
            }
            Box(modifier = Modifier.size(40.dp).background(Color.White, CircleShape), contentAlignment = Alignment.Center) { Text("🖩") }
        }

        Spacer(modifier = Modifier.height(20.dp))

        Card(modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Row(modifier = Modifier.fillMaxWidth().padding(20.dp), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Column {
                    Text("Monthly cost", fontSize = 12.sp, color = Color(0xFF6C7A89))
                    Text("₹${totalCost.toInt()}", fontSize = 26.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
                }
                Box(modifier = Modifier.width(1.dp).height(40.dp).background(Color(0xFFE5E7EB)))
                Column(horizontalAlignment = Alignment.End) {
                    Text("Monthly units", fontSize = 12.sp, color = BrandGreen)
                    Text("${totalKwh.toInt()} kWh", fontSize = 26.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
                }
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        appliances.forEach { app ->
            val icon = CATEGORY_ICONS[app.category] ?: "🔌"
            val dailyCost = (app.power_watts * app.usage_hours_day / 1000.0) * tariff

            Card(modifier = Modifier.fillMaxWidth().padding(bottom = 10.dp), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
                Row(modifier = Modifier.fillMaxWidth().padding(14.dp), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(
                            modifier = Modifier.size(48.dp).background(if (app.is_on) Color(0xFFECFDF5) else Color(0xFFF3F4F6), RoundedCornerShape(16.dp)),
                            contentAlignment = Alignment.Center
                        ) { Text(icon, fontSize = 22.sp) }
                        Spacer(modifier = Modifier.width(12.dp))
                        Column {
                            Text("${app.name} ›", fontWeight = FontWeight.Bold, color = Color(0xFF001F3F), fontSize = 15.sp,
                                modifier = Modifier.clickable { onEditClick(app.id) })
                            Text("${app.power_watts}W · ${app.usage_hours_day} hrs/day · ₹${dailyCost.toInt()}/day",
                                fontSize = 12.sp, color = Color(0xFF6C7A89))
                        }
                    }
                    Column(horizontalAlignment = Alignment.CenterHorizontally) {
                        Switch(
                            checked = app.is_on,
                            onCheckedChange = { onToggle(app.id, it) },
                            colors = SwitchDefaults.colors(checkedTrackColor = BrandGreen, uncheckedTrackColor = Color(0xFFE5E7EB))
                        )
                        Text(if (app.is_on) "ON" else "OFF", fontSize = 10.sp, fontWeight = FontWeight.Bold,
                            color = if (app.is_on) BrandGreen else Color(0xFF9CA3AF))
                    }
                }
            }
        }

        Spacer(modifier = Modifier.height(8.dp))
        OutlinedButton(
            onClick = onAddClick,
            modifier = Modifier.fillMaxWidth().height(56.dp),
            shape = RoundedCornerShape(20.dp),
            border = androidx.compose.foundation.BorderStroke(2.dp, BrandGreen),
            colors = ButtonDefaults.outlinedButtonColors(contentColor = BrandGreen)
        ) { Text("+ Add Appliance", fontSize = 16.sp, fontWeight = FontWeight.Bold) }

        Spacer(modifier = Modifier.height(100.dp))
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ApplianceForm(appliance: Appliance?, tariff: Double, onBack: () -> Unit, onSave: () -> Unit, onDelete: () -> Unit) {
    var name by remember { mutableStateOf(appliance?.name ?: "") }
    var category by remember { mutableStateOf(appliance?.category ?: "Other") }
    var watts by remember { mutableStateOf(appliance?.power_watts?.toString() ?: "") }
    var hours by remember { mutableStateOf(appliance?.usage_hours_day?.toString() ?: "") }
    var days by remember { mutableStateOf(appliance?.days_per_month?.toString() ?: "30") }
    var isOn by remember { mutableStateOf(appliance?.is_on ?: false) }
    var selectedIcon by remember { mutableStateOf(CATEGORY_ICONS[appliance?.category] ?: "❄️") }
    var showDeleteDialog by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    val w = watts.toIntOrNull() ?: 0
    val h = hours.toDoubleOrNull() ?: 0.0
    val d = days.toIntOrNull() ?: 30
    val kwh = (w * h * d) / 1000.0
    val cost = kwh * tariff

    if (showDeleteDialog) {
        AlertDialog(
            onDismissRequest = { showDeleteDialog = false },
            title = { Text("Delete Appliance") },
            text = { Text("Are you sure you want to delete ${appliance?.name}?") },
            confirmButton = {
                TextButton(onClick = {
                    scope.launch {
                        appliance?.id?.let { Supabase.client.from("user_appliances").delete { filter { eq("id", it) } } }
                        onDelete()
                    }
                }) { Text("Delete", color = Color(0xFFEF4444)) }
            },
            dismissButton = { TextButton(onClick = { showDeleteDialog = false }) { Text("Cancel") } }
        )
    }

    Column(modifier = Modifier.fillMaxSize().background(Color(0xFFF4F7FA)).padding(20.dp).verticalScroll(rememberScrollState())) {
        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 24.dp)) {
            Box(modifier = Modifier.size(36.dp).background(Color.White, CircleShape).clickable { onBack() }, contentAlignment = Alignment.Center) {
                Text("❮", fontWeight = FontWeight.Bold, fontSize = 16.sp)
            }
            Spacer(modifier = Modifier.width(16.dp))
            Text(if (appliance == null) "Add Appliance" else "Edit Appliance", fontSize = 22.sp, fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
        }

        OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Appliance Name") }, placeholder = { Text("e.g. Air Conditioner") }, modifier = Modifier.fillMaxWidth().padding(bottom = 12.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))

        // Icon picker
        Text("Icon", fontSize = 13.sp, color = Color(0xFF6C7A89), modifier = Modifier.padding(bottom = 8.dp))
        Row(modifier = Modifier.fillMaxWidth().padding(bottom = 12.dp), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            ALL_ICONS.take(7).forEach { ico ->
                Box(
                    modifier = Modifier.size(46.dp)
                        .background(if (ico == selectedIcon) Color(0xFFF0FDF4) else Color.White, RoundedCornerShape(14.dp))
                        .then(if (ico == selectedIcon) Modifier else Modifier)
                        .clickable { selectedIcon = ico },
                    contentAlignment = Alignment.Center
                ) {
                    Text(ico, fontSize = 20.sp)
                }
            }
        }

        OutlinedTextField(value = watts, onValueChange = { watts = it }, label = { Text("Power Rating (Watts)") }, modifier = Modifier.fillMaxWidth().padding(bottom = 12.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))

        Row(modifier = Modifier.fillMaxWidth().padding(bottom = 12.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            OutlinedTextField(value = hours, onValueChange = { hours = it }, label = { Text("Usage/day (hrs)") }, modifier = Modifier.weight(1f), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))
            OutlinedTextField(value = days, onValueChange = { days = it }, label = { Text("Days/month") }, modifier = Modifier.weight(1f), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))
        }

        Card(modifier = Modifier.fillMaxWidth().padding(bottom = 12.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Row(modifier = Modifier.fillMaxWidth().padding(16.dp), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Column {
                    Text("Currently ON", fontWeight = FontWeight.Bold, color = Color(0xFF001F3F))
                    Text("Optional running status", fontSize = 12.sp, color = Color.Gray)
                }
                Switch(checked = isOn, onCheckedChange = { isOn = it }, colors = SwitchDefaults.colors(checkedTrackColor = BrandGreen))
            }
        }

        Card(modifier = Modifier.fillMaxWidth().padding(bottom = 16.dp), colors = CardDefaults.cardColors(containerColor = Color(0xFF0B1521))) {
            Column(modifier = Modifier.padding(20.dp)) {
                Text("Live estimate", color = Color.Gray, fontSize = 12.sp)
                Spacer(modifier = Modifier.height(12.dp))
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                    Column {
                        Text("Monthly consumption", color = Color.Gray, fontSize = 12.sp)
                        Text("${kwh.toInt()} kWh", color = Color.White, fontSize = 24.sp, fontWeight = FontWeight.Bold)
                    }
                    Column(horizontalAlignment = Alignment.End) {
                        Text("Monthly cost", color = Color.Gray, fontSize = 12.sp)
                        Text("₹${cost.toInt()}", color = BrandGreen, fontSize = 24.sp, fontWeight = FontWeight.Bold)
                    }
                }
                Spacer(modifier = Modifier.height(8.dp))
                Text("Based on your tariff of ₹${"%.2f".format(tariff)}/kWh", color = Color.Gray, fontSize = 12.sp)
            }
        }

        Button(
            onClick = {
                scope.launch {
                    try {
                        val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                        val payload = Appliance(id = appliance?.id ?: "", user_id = user.id, name = name, category = category, power_watts = w, usage_hours_day = h, days_per_month = d, is_on = isOn)
                        if (appliance == null) {
                            Supabase.client.from("user_appliances").insert(payload)
                        } else {
                            Supabase.client.from("user_appliances").update({
                                set("name", payload.name); set("category", payload.category)
                                set("power_watts", payload.power_watts); set("usage_hours_day", payload.usage_hours_day)
                                set("days_per_month", payload.days_per_month); set("is_on", payload.is_on)
                            }) { filter { eq("id", payload.id) } }
                        }
                        onSave()
                    } catch (e: Exception) { e.printStackTrace() }
                }
            },
            modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(16.dp),
            colors = ButtonDefaults.buttonColors(containerColor = BrandGreen)
        ) { Text(if (appliance == null) "Add Appliance" else "Save Changes", fontSize = 16.sp, fontWeight = FontWeight.Bold) }

        if (appliance != null) {
            Spacer(modifier = Modifier.height(12.dp))
            OutlinedButton(
                onClick = { showDeleteDialog = true },
                modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(16.dp),
                border = androidx.compose.foundation.BorderStroke(1.dp, Color(0xFFEF4444)),
                colors = ButtonDefaults.outlinedButtonColors(contentColor = Color(0xFFEF4444))
            ) { Text("Delete Appliance", fontSize = 16.sp, fontWeight = FontWeight.Bold) }
        }

        Spacer(modifier = Modifier.height(100.dp))
    }
}
