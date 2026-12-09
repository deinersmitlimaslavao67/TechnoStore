import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiClient } from '../../frontend/assets/js/core/api-client.js';

describe('ApiClient', () => {
  beforeEach(() => {
    globalThis.fetch = vi.fn();
  });

  it('sends GET parameters cleanly and invokes loader unless action is silent', async () => {
    const loader = {
      start: vi.fn(),
      stop: vi.fn()
    };
    globalThis.fetch.mockResolvedValue({
      ok: true,
      json: async () => ({ success: true, data: [{ id: 1 }] })
    });

    const client = new ApiClient({
      endpoint: 'backend/endpoints/api.php',
      loader,
      silentActions: ['tienda']
    });

    const silentRes = await client.get('tienda');
    expect(silentRes.success).toBe(true);
    expect(loader.start).not.toHaveBeenCalled();

    const activeRes = await client.get('buscar_productos', { q: 'laptop' });
    expect(activeRes.data).toHaveLength(1);
    expect(loader.start).toHaveBeenCalledTimes(1);
    expect(loader.stop).toHaveBeenCalledTimes(1);
    expect(globalThis.fetch).toHaveBeenLastCalledWith(
      'backend/endpoints/api.php?action=buscar_productos&q=laptop',
      expect.objectContaining({ credentials: 'same-origin' })
    );
  });

  it('normalizes invalid or network error responses', async () => {
    globalThis.fetch.mockRejectedValue(new Error('Network down'));
    const client = new ApiClient();

    const res = await client.post('crear_pedido', { metodo_pago: 'PSE' });
    expect(res).toEqual({ success: false, error: 'No se pudo conectar con el servidor.' });
  });
});
