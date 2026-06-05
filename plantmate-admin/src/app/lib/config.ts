export function getApiBaseUrl() {
  return process.env.PLANTMATE_API_URL?.trim() || "http://127.0.0.1:8000";
}
