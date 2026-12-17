package com.agentmobile.glpi.data

import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONObject
import java.util.concurrent.TimeUnit

class ApiClient {

    private val client: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(20, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .writeTimeout(30, TimeUnit.SECONDS)
        .build()

    private val jsonMediaType = "application/json; charset=utf-8".toMediaType()

    fun enroll(
        serverBaseUrl: String,
        enrollmentToken: String,
        snapshot: DeviceSnapshot
    ): ApiResult<EnrollResult> {
        val jsonBody = snapshot.toEnrollJson(enrollmentToken).toString()
        val parser: (JSONObject) -> EnrollResult = { json ->
            val token = json.optString("device_token", "")
            if (token.isBlank()) {
                throw IllegalStateException("Servidor não retornou device_token.")
            }
            EnrollResult(
                deviceId = json.optInt("device_id", 0),
                phoneId = json.optInt("phone_id", 0),
                deviceToken = token,
                policy = AgentPolicy.fromJson(json.optJSONObject("policy"))
            )
        }

        return postWithFallback(serverBaseUrl, "enroll", null, jsonBody, parser)
    }

    fun sendInventory(
        serverBaseUrl: String,
        deviceToken: String,
        snapshot: DeviceSnapshot,
        apps: List<AppEntry>,
        location: LocationPayload?
    ): ApiResult<AgentPolicy> {
        val jsonBody = snapshot.toInventoryJson(apps, location).toString()
        return postWithFallback(serverBaseUrl, "inventory", deviceToken, jsonBody) { json ->
            AgentPolicy.fromJson(json.optJSONObject("policy"))
        }
    }

    fun sendHeartbeat(
        serverBaseUrl: String,
        deviceToken: String,
        snapshot: DeviceSnapshot,
        location: LocationPayload?
    ): ApiResult<AgentPolicy> {
        val jsonBody = snapshot.toHeartbeatJson(location).toString()
        return postWithFallback(serverBaseUrl, "heartbeat", deviceToken, jsonBody) { json ->
            AgentPolicy.fromJson(json.optJSONObject("policy"))
        }
    }

    fun authenticateAdmin(
        serverBaseUrl: String,
        deviceToken: String,
        username: String,
        password: String
    ): ApiResult<AdminUser> {
        val jsonBody = JSONObject().apply {
            put("username", username)
            put("password", password)
        }.toString()

        return postWithFallback(serverBaseUrl, "admin-auth", deviceToken, jsonBody) { json ->
            val userObj = json.optJSONObject("user")
            AdminUser(
                id = userObj?.optInt("id", 0) ?: 0,
                login = userObj?.optString("login", username).orEmpty(),
                name = userObj?.optString("name", username).orEmpty()
            )
        }
    }

    fun fetchLatestVersion(serverBaseUrl: String): ApiResult<VersionInfo> {
        val base = serverBaseUrl.trimEnd('/')
        val parser: (JSONObject) -> VersionInfo = { json ->
            VersionInfo(
                latestApkVersion = json.optString("latest_apk_version", "").trim(),
                latestApkUrl = json.optString("latest_apk_url", "").trim()
            )
        }

        val primaryReq = Request.Builder()
            .url("$base/plugins/agentmobile/front/api.php?action=version")
            .get()
            .header("Accept", "application/json")
            .build()

        val primaryResult = execute(primaryReq, parser)
        if (primaryResult.success || primaryResult.httpCode !in setOf(404, 405, 500)) {
            return primaryResult
        }

        val fallbackReq = Request.Builder()
            .url("$base/plugins/agentmobile/api/version")
            .get()
            .header("Accept", "application/json")
            .build()

        return execute(fallbackReq, parser)
    }

    /**
     * Envia para o endpoint universal (/plugins/agentmobile/front/api.php?action=<action>),
     * que funciona em GLPI 10/11/12 (Nginx/Apache) sem depender do cache de rotas Symfony.
     * Caso receba 404/405/500, tenta automaticamente a rota Symfony (/plugins/agentmobile/api/<action>).
     */
    private fun <T> postWithFallback(
        serverBaseUrl: String,
        action: String,
        bearerToken: String?,
        jsonBody: String,
        parser: (JSONObject) -> T
    ): ApiResult<T> {
        val base = serverBaseUrl.trimEnd('/')
        val primaryUrl = "$base/plugins/agentmobile/front/api.php?action=$action"
        val primaryResult = execute(buildPost(primaryUrl, bearerToken, jsonBody), parser)
        if (primaryResult.success || primaryResult.httpCode !in setOf(404, 405, 500)) {
            return primaryResult
        }

        val fallbackUrl = "$base/plugins/agentmobile/api/$action"
        return execute(buildPost(fallbackUrl, bearerToken, jsonBody), parser)
    }

    private fun buildPost(url: String, bearerToken: String?, jsonBody: String): Request {
        val builder = Request.Builder()
            .url(url)
            .post(jsonBody.toRequestBody(jsonMediaType))
            .header("Accept", "application/json")

        if (!bearerToken.isNullOrBlank()) {
            builder.header("Authorization", "Bearer $bearerToken")
            builder.header("X-Agent-Token", bearerToken)
        }
        return builder.build()
    }

    private fun <T> execute(request: Request, parser: (JSONObject) -> T): ApiResult<T> {
        return try {
            client.newCall(request).execute().use { response ->
                val rawBody = response.body?.string().orEmpty()
                val json = runCatching { JSONObject(rawBody) }.getOrNull()

                if (!response.isSuccessful) {
                    val errField = json?.opt("error")
                    val msgField = json?.optString("message").takeIf { !it.isNullOrBlank() && it != "null" }
                    val serverErr = when {
                        errField is String && errField.isNotBlank() -> errField
                        !msgField.isNullOrBlank() -> "HTTP ${response.code}: $msgField"
                        else -> "HTTP ${response.code}: ${rawBody.take(180).ifBlank { response.message }}"
                    }
                    return ApiResult(
                        success = false,
                        errorMessage = serverErr,
                        httpCode = response.code
                    )
                }

                val parsed = parser(json ?: JSONObject())
                ApiResult(success = true, data = parsed, httpCode = response.code)
            }
        } catch (e: Exception) {
            ApiResult(
                success = false,
                errorMessage = e.message ?: "Erro de rede ao comunicar com o GLPI."
            )
        }
    }
}
