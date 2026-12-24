package com.smartvolt.app

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.github.jan.supabase.gotrue.auth
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ForgotPasswordScreen(onNavigateBack: () -> Unit) {
    var email by remember { mutableStateOf("") }
    var isLoading by remember { mutableStateOf(false) }
    var msg by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    val bgColor = Color(0xFFF4F7FA)

    Column(modifier = Modifier.fillMaxSize().background(bgColor).padding(24.dp)) {
        Spacer(modifier = Modifier.height(24.dp))
        Box(modifier = Modifier.size(36.dp).background(Color.White, RoundedCornerShape(18.dp)).clickable { onNavigateBack() }, contentAlignment = Alignment.Center) {
            Text("❮", color = Color(0xFF001F3F), fontWeight = FontWeight.Bold)
        }
        
        Spacer(modifier = Modifier.height(24.dp))
        Text("Reset Password", color = Color(0xFF001F3F), fontSize = 28.sp, fontWeight = FontWeight.Bold)
        Text("Enter your email and we will send you a reset link.", color = Color.Gray, fontSize = 14.sp)
        
        Spacer(modifier = Modifier.height(24.dp))
        Text("Email", color = Color(0xFF001F3F), fontSize = 14.sp, fontWeight = FontWeight.SemiBold)
        OutlinedTextField(value = email, onValueChange = { email = it }, modifier = Modifier.fillMaxWidth().padding(top = 4.dp, bottom = 16.dp), shape = RoundedCornerShape(12.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))

        if (msg != null) { Text(msg!!, color = BrandGreen, fontSize = 14.sp); Spacer(modifier = Modifier.height(8.dp)) }

        Button(
            onClick = {
                scope.launch {
                    isLoading = true; msg = null
                    try {
                        Supabase.client.auth.resetPasswordForEmail(email = email)
                        msg = "Reset link sent successfully!"
                    } catch (e: Exception) { msg = e.localizedMessage }
                    finally { isLoading = false }
                }
            },
            modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(12.dp), colors = ButtonDefaults.buttonColors(containerColor = BrandGreen)
        ) {
            if (isLoading) CircularProgressIndicator(color = Color.White, modifier = Modifier.size(24.dp))
            else Text("Send Reset Link", fontSize = 16.sp, fontWeight = FontWeight.Bold)
        }
    }
}
