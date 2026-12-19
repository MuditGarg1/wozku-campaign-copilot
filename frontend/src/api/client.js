import axios from 'axios'

let unauthorizedHandler = null

export function setUnauthorizedHandler(handler) {
  unauthorizedHandler = handler
}

export async function fetchCsrfCookie() {
  await axios.get('/sanctum/csrf-cookie', {
    withCredentials: true,
    headers: {
      Accept: 'application/json',
    },
  })
}

const apiClient = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

apiClient.interceptors.response.use(
  (response) => response,
  async (error) => {
    const status = error.response?.status
    const originalRequest = error.config

    if (status === 419 && originalRequest && !originalRequest._retriedCsrf) {
      originalRequest._retriedCsrf = true
      await fetchCsrfCookie()
      return apiClient(originalRequest)
    }

    if (status === 401 && unauthorizedHandler) {
      const requestUrl = originalRequest?.url || ''
      if (!requestUrl.endsWith('/login')) {
        unauthorizedHandler()
      }
    }

    return Promise.reject(error)
  },
)

export default apiClient
