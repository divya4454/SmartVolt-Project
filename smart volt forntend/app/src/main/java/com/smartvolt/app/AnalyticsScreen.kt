package com.smartvolt.app

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.github.jan.supabase.gotrue.auth
import io.github.jan.supabase.postgrest.from
import kotlinx.coroutines.launch

@Composable
fun AnalyticsScreen() {
    var appliances by remember { mutableStateOf<List<Appliance>>(emptyList()) }
    var selectedTab by remember { mutableStateOf("Week") }
    val scope = rememberCoroutineScope()

    LaunchedEffect(Unit) {
        scope.launch {
            try {
                val user = Supabase.client.auth.currentUserOrNull() ?: return@launch
                appliances = Supabase.client.from("user_appliances")
                    .select { filter { eq("user_id", user.id) } }
                    .decodeList<Appliance>()
            } catch (e: Exception) { e.printStackTrace() }
        }
    }

    val dailyTotal = appliances.sumOf { (it.power_watts * it.usage_hours_day) / 1000.0 }
    val weeklyTotal = dailyTotal * 7
    val monthlyTotal = appliances.sumOf { (it.power_watts * it.usage_hours_day * it.days_per_month) / 1000.0 }
    
    val currentTotal = when(selectedTab) {
        "Day" -> dailyTotal
        "Week" -> weeklyTotal
        else -> monthlyTotal
    }
    
    val bgColor = Color(0xFFF4F7FA)
    val darkBlue = Color(0xFF001F3F)

    Column(modifier = Modifier.fillMaxSize().background(bgColor).padding(20.dp).verticalScroll(rememberScrollState())) {
        
        Text("Energy Analytics", fontSize = 24.sp, fontWeight = FontWeight.Bold, color = darkBlue)
        Text("Understand where your units go", fontSize = 13.sp, color = Color(0xFF6C7A89), modifier = Modifier.padding(bottom = 20.dp))

        // Tabs
        Row(modifier = Modifier.fillMaxWidth().background(Color.White, RoundedCornerShape(12.dp)).padding(4.dp)) {
            listOf("Day", "Week", "Month").forEach { tab ->
                val isActive = selectedTab == tab
                Box(
                    modifier = Modifier.weight(1f).background(if (isActive) darkBlue else Color.Transparent, RoundedCornerShape(8.dp)).padding(vertical = 10.dp),
                    contentAlignment = Alignment.Center
                ) {
                    TextButton(onClick = { selectedTab = tab }, modifier = Modifier.fillMaxSize(), contentPadding = PaddingValues(0.dp)) {
                        Text(tab, color = if (isActive) Color.White else Color(0xFF6C7A89), fontWeight = FontWeight.SemiBold, fontSize = 14.sp)
                    }
                }
            }
        }

        Spacer(modifier = Modifier.height(20.dp))

        // Card 1: Line Chart
        Card(modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Column(modifier = Modifier.padding(20.dp)) {
                val title = when(selectedTab) { "Day" -> "Today's trend"; "Week" -> "Last 7 days"; else -> "This Month" }
                Text(title, fontSize = 12.sp, color = Color(0xFF6C7A89))
                Row(verticalAlignment = Alignment.Bottom) {
                    Text("${currentTotal.toFixed1()}", fontSize = 28.sp, fontWeight = FontWeight.ExtraBold, color = darkBlue)
                    Text(" kWh", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = Color(0xFF6C7A89), modifier = Modifier.padding(bottom = 4.dp))
                }
                Spacer(modifier = Modifier.height(20.dp))
                val pts = when(selectedTab) { "Day" -> 5; "Week" -> 7; else -> 4 }
                SimpleLineChart(currentTotal / pts, pts)
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        // Card 2: Bar Chart
        Card(modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Column(modifier = Modifier.padding(20.dp)) {
                val title = when(selectedTab) { "Day" -> "Daily consumption"; "Week" -> "Weekly consumption"; else -> "Monthly consumption" }
                val sub = when(selectedTab) { "Day" -> "Today, by time"; "Week" -> "This week, by day"; else -> "This month, by week" }
                Text(title, fontSize = 16.sp, fontWeight = FontWeight.Bold, color = darkBlue)
                Text(sub, fontSize = 12.sp, color = Color(0xFF6C7A89))
                Spacer(modifier = Modifier.height(20.dp))
                val bars = when(selectedTab) { "Day" -> 4; "Week" -> 7; else -> 4 }
                SimpleBarChart(currentTotal, bars)
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        // Card 3: Appliance-wise Doughnut
        Card(modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White)) {
            Column(modifier = Modifier.padding(20.dp)) {
                Text("Appliance-wise consumption", fontSize = 16.sp, fontWeight = FontWeight.Bold, color = darkBlue)
                Spacer(modifier = Modifier.height(30.dp))
                Box(modifier = Modifier.fillMaxWidth().height(200.dp), contentAlignment = Alignment.Center) {
                    DoughnutChart(appliances, selectedTab)
                    Column(horizontalAlignment = Alignment.CenterHorizontally) {
                        Text("${currentTotal.toInt()}", fontSize = 32.sp, fontWeight = FontWeight.ExtraBold, color = darkBlue)
                        val txt = when(selectedTab) { "Day" -> "kWh today"; "Week" -> "kWh this week"; else -> "kWh this month" }
                        Text(txt, fontSize = 10.sp, color = Color(0xFF6C7A89))
                    }
                }
                Spacer(modifier = Modifier.height(20.dp))
                
                appliances.take(4).forEachIndexed { i, app ->
                    val colors = listOf(darkBlue, BrandGreen, Color(0xFF3B82F6), Color(0xFFF59E0B))
                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 6.dp)) {
                        Box(modifier = Modifier.size(12.dp).background(colors[i % colors.size], CircleShape))
                        Spacer(modifier = Modifier.width(8.dp))
                        Text(app.name, fontSize = 12.sp, color = Color(0xFF6C7A89))
                    }
                }
            }
        }

        Spacer(modifier = Modifier.height(100.dp))
    }
}

@Composable
fun SimpleLineChart(avgPoint: Double, pts: Int) {
    val green = BrandGreen
    Canvas(modifier = Modifier.fillMaxWidth().height(120.dp)) {
        val w = size.width
        val h = size.height
        val stepX = if(pts > 1) w / (pts - 1) else w
        
        var prevX = 0f
        var prevY = h
        
        for (i in 0 until pts) {
            val variance = 1.0f + (Math.random().toFloat() * 0.4f - 0.2f)
            val v = (avgPoint * variance).toFloat()
            val y = h - (minOf(v / (avgPoint.toFloat() * 1.5f + 0.1f), 1f) * h)
            val x = i * stepX
            
            if (i > 0) {
                drawLine(color = green, start = androidx.compose.ui.geometry.Offset(prevX, prevY), end = androidx.compose.ui.geometry.Offset(x, y), strokeWidth = 8f, cap = StrokeCap.Round)
            }
            drawCircle(color = green, radius = 10f, center = androidx.compose.ui.geometry.Offset(x, y))
            drawCircle(color = Color.White, radius = 6f, center = androidx.compose.ui.geometry.Offset(x, y))
            
            prevX = x
            prevY = y
        }
    }
}

@Composable
fun SimpleBarChart(total: Double, bars: Int) {
    val blue = Color(0xFF001F3F)
    Canvas(modifier = Modifier.fillMaxWidth().height(150.dp)) {
        val w = size.width
        val h = size.height
        val avg = (total / bars).toFloat()
        
        val vals = List(bars) { avg * (1f + (Math.random().toFloat() * 0.4f - 0.2f)) }
        val maxV = vals.maxOrNull() ?: 1f
        
        val barW = w / (bars * 2f)
        val gap = (w - (barW * bars)) / (bars - 1).coerceAtLeast(1)
        
        vals.forEachIndexed { i, v ->
            val barH = (v / (maxV + 0.1f)) * h
            val x = i * (barW + gap)
            val y = h - barH
            drawRoundRect(color = blue, topLeft = androidx.compose.ui.geometry.Offset(x, y), size = androidx.compose.ui.geometry.Size(barW, barH), cornerRadius = CornerRadius(16f, 16f))
        }
    }
}

@Composable
fun DoughnutChart(appliances: List<Appliance>, range: String) {
    val colors = listOf(Color(0xFF001F3F), BrandGreen, Color(0xFF3B82F6), Color(0xFFF59E0B), Color(0xFF8B5CF6))
    Canvas(modifier = Modifier.size(180.dp)) {
        if (appliances.isEmpty()) {
            drawArc(color = Color(0xFFE5E7EB), startAngle = 0f, sweepAngle = 360f, useCenter = false, style = Stroke(width = 60f, cap = StrokeCap.Round))
            return@Canvas
        }
        
        val total = appliances.sumOf { 
            val d = (it.power_watts * it.usage_hours_day) / 1000.0
            when(range) { "Day" -> d; "Week" -> d*7; else -> d * (it.days_per_month) }
        }.toFloat()
        
        var currentStart = -90f
        
        appliances.forEachIndexed { i, app ->
            val d = (app.power_watts * app.usage_hours_day) / 1000.0
            val kwh = when(range) { "Day" -> d; "Week" -> d*7; else -> d * (app.days_per_month) }.toFloat()
            val sweep = if(total > 0) (kwh / total) * 360f else 0f
            if(sweep > 0) {
                drawArc(
                    color = colors[i % colors.size],
                    startAngle = currentStart,
                    sweepAngle = sweep - 2f,
                    useCenter = false,
                    style = Stroke(width = 60f, cap = StrokeCap.Round)
                )
                currentStart += sweep
            }
        }
    }
}
