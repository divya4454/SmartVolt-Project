package com.smartvolt.app

import io.github.jan.supabase.SupabaseClient
import io.github.jan.supabase.createSupabaseClient
import io.github.jan.supabase.gotrue.Auth
import io.github.jan.supabase.gotrue.auth
import io.github.jan.supabase.postgrest.Postgrest
import io.github.jan.supabase.serializer.KotlinXSerializer
import kotlinx.serialization.json.Json

object Supabase {
    val client: SupabaseClient = createSupabaseClient(
        supabaseUrl = "https://xweqtqlfvwihoesqimwu.supabase.co",
        supabaseKey = "sb_publishable_tEDd-GsFZFSFK-9zqojzIQ_V1wPQKJP"
    ) {
        install(Auth)
        install(Postgrest)
        defaultSerializer = KotlinXSerializer(Json { ignoreUnknownKeys = true })
    }
}
