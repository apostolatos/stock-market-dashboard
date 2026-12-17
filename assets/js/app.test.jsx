// @vitest-environment jsdom
import React from 'react';
import { afterEach, expect, test, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('react-chartjs-2', () => ({ Bar: () => <div data-testid="chart" /> }));

import { App } from './app.jsx';

afterEach(() => {
    cleanup();
    document.getElementById('root')?.remove();
    vi.unstubAllGlobals();
});

test('submits the form and renders returned prices', async () => {
    const root = document.createElement('div');
    root.id = 'root';
    root.dataset.csrfToken = 'session-token';
    document.body.appendChild(root);
    const fetchMock = vi.fn().mockResolvedValue({
        ok: true,
        json: async () => ({ quotes: [{ date: '2025-01-02', open: 1, high: 2, low: 0.5, close: 1.5, volume: 10 }] }),
    });
    vi.stubGlobal('fetch', fetchMock);
    render(<App />);
    fireEvent.change(screen.getByLabelText('Company symbol'), { target: { value: 'AAPL' } });
    fireEvent.change(screen.getByLabelText('Start date'), { target: { value: '2025-01-01' } });
    fireEvent.change(screen.getByLabelText('End date'), { target: { value: '2025-01-03' } });
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'test@example.com' } });
    fireEvent.click(screen.getByRole('button', { name: 'Find prices' }));

    expect(await screen.findByText('2025-01-02')).toBeTruthy();
    expect(screen.getByTestId('chart')).toBeTruthy();
    expect(fetchMock.mock.calls[0][1].headers['X-CSRF-Token']).toBe('session-token');
});

test('shows a server error', async () => {
    const root = document.createElement('div');
    root.id = 'root';
    document.body.appendChild(root);
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, json: async () => ({ error: 'Provider unavailable.' }) }));
    render(<App />);
    fireEvent.change(screen.getByLabelText('Company symbol'), { target: { value: 'AAPL' } });
    fireEvent.change(screen.getByLabelText('Start date'), { target: { value: '2025-01-01' } });
    fireEvent.change(screen.getByLabelText('End date'), { target: { value: '2025-01-03' } });
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'test@example.com' } });
    fireEvent.click(screen.getByRole('button', { name: 'Find prices' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toBe('Provider unavailable.'));
});


test('demo mode displays sample prices without asking for an email', async () => {
    const root = document.createElement('div');
    root.id = 'root';
    root.dataset.demo = 'true';
    root.dataset.csrfToken = 'session-token';
    document.body.appendChild(root);
    const fetchMock = vi.fn().mockResolvedValue({
        ok: true,
        json: async () => ({ mode: 'demo', quotes: [{ date: '2025-01-02', open: 100, high: 104, low: 99, close: 103, volume: 1200000 }] }),
    });
    vi.stubGlobal('fetch', fetchMock);

    render(<App />);
    expect(screen.getByRole('status').textContent).toContain('fictional');
    expect(screen.queryByLabelText('Email')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Find prices' }));
    expect(await screen.findByText('AAPL - sample data')).toBeTruthy();
    expect(JSON.parse(fetchMock.mock.calls[0][1].body).symbol).toBe('AAPL');
});
