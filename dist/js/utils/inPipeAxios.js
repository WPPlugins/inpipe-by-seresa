import axios from "axios";
import env from "@free/inPipeEnvHandler";

const api = axios.create({
  baseURL: env.apiUrl,
  withCredentials: true,
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json, */*;q=0.1",
  },
});

// Add nonce to every request
api.interceptors.request.use(
  (config) => {
    // Get the REST API nonce
    const nonce = env.getNonce();

    // Always add nonce if available
    if (nonce) {
      config.headers["X-WP-Nonce"] = nonce;
    }

    // debug log removed for production

    return config;
  },
  (error) => Promise.reject(error),
);

// Handle REST errors
api.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error?.response?.status;
    const message = error?.message || "Unknown Axios error";
    const responseData = error?.response?.data;

    // debug log removed for production

    return Promise.reject(error);
  },
);

export default api;