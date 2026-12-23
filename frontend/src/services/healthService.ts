export interface HealthResponse {
  status: 'online'
  service: string
}

export async function getHealthStatus(
  signal?: AbortSignal,
): Promise<HealthResponse> {
  const response = await fetch('/api/health', {
    method: 'GET',
    headers: {
      Accept: 'application/json',
    },
    signal,
  })

  if (!response.ok) {
    throw new Error(`API request failed: ${response.status}`)
  }

  const data: unknown = await response.json()

  if (
    typeof data !== 'object' ||
    data === null ||
    !('status' in data) ||
    !('service' in data) ||
    data.status !== 'online' ||
    typeof data.service !== 'string'
  ) {
    throw new Error('Invalid health response')
  }

  return {
    status: data.status,
    service: data.service,
  }
}