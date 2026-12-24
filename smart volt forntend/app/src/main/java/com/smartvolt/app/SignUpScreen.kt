package com.smartvolt.app

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.github.jan.supabase.gotrue.providers.builtin.Email
import io.github.jan.supabase.gotrue.auth
import kotlinx.coroutines.launch
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SignUpScreen(onNavigateBack: () -> Unit) {
    var fullName by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var confirmPassword by remember { mutableStateOf("") }
    var homeType by remember { mutableStateOf("Apartment") }
    
    var isLoading by remember { mutableStateOf(false) }
    var errorMsg by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    val bgColor = Color(0xFFF4F7FA)
    val textColor = Color(0xFF001F3F)

    Column(
        modifier = Modifier.fillMaxSize().background(bgColor).padding(24.dp).verticalScroll(rememberScrollState()),
        horizontalAlignment = Alignment.Start
    ) {
        Spacer(modifier = Modifier.height(24.dp))
        Box(modifier = Modifier.size(36.dp).background(Color.White, RoundedCornerShape(18.dp)).clickable { onNavigateBack() }, contentAlignment = Alignment.Center) {
            Text("❮", color = textColor, fontWeight = FontWeight.Bold)
        }
        
        Spacer(modifier = Modifier.height(24.dp))
        Text("Create your account", color = textColor, fontSize = 28.sp, fontWeight = FontWeight.Bold)
        Text("Set up your home to start tracking energy costs.", color = Color.Gray, fontSize = 14.sp)
        
        Spacer(modifier = Modifier.height(24.dp))
        
        Text("Full Name", color = textColor, fontSize = 14.sp, fontWeight = FontWeight.SemiBold)
        OutlinedTextField(value = fullName, onValueChange = { fullName = it }, modifier = Modifier.fillMaxWidth().padding(top = 4.dp, bottom = 16.dp), shape = RoundedCornerShape(12.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))

        Text("Email", color = textColor, fontSize = 14.sp, fontWeight = FontWeight.SemiBold)
        OutlinedTextField(value = email, onValueChange = { email = it }, modifier = Modifier.fillMaxWidth().padding(top = 4.dp, bottom = 16.dp), shape = RoundedCornerShape(12.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))

        Text("Phone Number", color = textColor, fontSize = 14.sp, fontWeight = FontWeight.SemiBold)
        OutlinedTextField(value = phone, onValueChange = { phone = it }, modifier = Modifier.fillMaxWidth().padding(top = 4.dp, bottom = 16.dp), shape = RoundedCornerShape(12.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))

        Text("Password", color = textColor, fontSize = 14.sp, fontWeight = FontWeight.SemiBold)
        OutlinedTextField(value = password, onValueChange = { password = it }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth().padding(top = 4.dp, bottom = 16.dp), shape = RoundedCornerShape(12.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))

        Text("Confirm Password", color = textColor, fontSize = 14.sp, fontWeight = FontWeight.SemiBold)
        OutlinedTextField(value = confirmPassword, onValueChange = { confirmPassword = it }, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth().padding(top = 4.dp, bottom = 16.dp), shape = RoundedCornerShape(12.dp), colors = TextFieldDefaults.outlinedTextFieldColors(containerColor = Color.White))

        if (errorMsg != null) { Text(errorMsg!!, color = Color.Red, fontSize = 14.sp); Spacer(modifier = Modifier.height(8.dp)) }

        Button(
            onClick = {
                if (password != confirmPassword) { errorMsg = "Passwords do not match"; return@Button }
                scope.launch {
                    isLoading = true; errorMsg = null
                    try {
                        Supabase.client.auth.signUpWith(Email) {
                            this.email = email
                            this.password = password
                            this.data = buildJsonObject {
                                put("full_name", fullName)
                                put("phone_number", phone)
                                put("home_type", homeType)
                            }
                        }
                        onNavigateBack() // Go back to login
                    } catch (e: Exception) { errorMsg = e.localizedMessage }
                    finally { isLoading = false }
                }
            },
            modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(12.dp), colors = ButtonDefaults.buttonColors(containerColor = BrandGreen)
        ) {
            if (isLoading) CircularProgressIndicator(color = Color.White, modifier = Modifier.size(24.dp))
            else Text("Create Account", fontSize = 16.sp, fontWeight = FontWeight.Bold)
        }

        Spacer(modifier = Modifier.height(16.dp))
        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.Center) {
            Text("Already have an account? ", color = Color.Gray)
            Text("Login", color = Color(0xFF2980B9), fontWeight = FontWeight.Bold, modifier = Modifier.clickable { onNavigateBack() })
        }
        Spacer(modifier = Modifier.height(32.dp))
    }
}
