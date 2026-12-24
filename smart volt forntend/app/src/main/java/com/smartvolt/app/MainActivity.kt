package com.smartvolt.app

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContent {
            MaterialTheme {
                Surface(
                    modifier = Modifier.fillMaxSize(),
                    color = MaterialTheme.colorScheme.background
                ) {
                    var currentScreen by remember { mutableStateOf("Splash") }

                    when (currentScreen) {
                        "Splash" -> {
                            SplashScreen()
                            // Simulate splash delay then go to login
                            LaunchedEffect(Unit) {
                                kotlinx.coroutines.delay(2000)
                                currentScreen = "Login"
                            }
                        }
                        "Login" -> LoginScreen(
                            onNavigateToSignUp = { currentScreen = "SignUp" },
                            onNavigateToForgot = { currentScreen = "Forgot" },
                            onLoginSuccess = { currentScreen = "MainApp" }
                        )
                        "MainApp" -> MainAppScreen(onLogout = { currentScreen = "Login" })
                        "SignUp" -> SignUpScreen(
                            onNavigateBack = { currentScreen = "Login" }
                        )
                        "Forgot" -> ForgotPasswordScreen(
                            onNavigateBack = { currentScreen = "Login" }
                        )
                    }
                }
            }
        }
    }
}
