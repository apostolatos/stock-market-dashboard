import React, { useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Chart as ChartJS, CategoryScale, LinearScale, BarElement, Tooltip, Legend } from 'chart.js';
import { Bar } from 'react-chartjs-2';
import '../css/app.css';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip, Legend);

export function App() {
    const isDemo = document.getElementById('root')?.dataset.demo === 'true';
    const [form, setForm] = useState(isDemo
        ? { symbol: 'AAPL', startDate: '2025-01-02', endDate: '2025-01-06', email: '' }
        : { symbol: '', startDate: '', endDate: '', email: '' });
    const [errors, setErrors] = useState({});
    const [quotes, setQuotes] = useState(null);
    const [resultSymbol, setResultSymbol] = useState('');
    const [loading, setLoading] = useState(false);

    async function submit(event) {
        event.preventDefault();
        setLoading(true);
        setErrors({});
        setQuotes(null);
        try {
            const response = await fetch('/api/quotes', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.getElementById('root').dataset.csrfToken },
                body: JSON.stringify(form),
            });
            const result = await response.json();
            if (!response.ok) {
                setErrors(result.errors || { general: result.error || 'Request failed.' });
            } else {
                setResultSymbol(form.symbol.toUpperCase());
                setQuotes(result.quotes);
            }
        } catch {
            setErrors({ general: 'Could not reach the server. Please try again.' });
        } finally {
            setLoading(false);
        }
    }

    function field(name, label, type = 'text') {
        return <label>{label}
            <input type={type} value={form[name]} onChange={event => setForm({ ...form, [name]: event.target.value })} required />
            {errors[name] && <span className="error">{errors[name]}</span>}
        </label>;
    }

    return <div className="container">
        <h1>Stock prices</h1>
        {isDemo
            ? <p role="status"><strong>Demo mode:</strong> fictional AAPL prices for January 2-6, 2025. No email is sent.</p>
            : <p>Look up daily prices for a company symbol. The data source provides the latest 100 trading days.</p>}
        <form onSubmit={submit}>
            {field('symbol', 'Company symbol')}
            {field('startDate', 'Start date', 'date')}
            {field('endDate', 'End date', 'date')}
            {!isDemo && field('email', 'Email', 'email')}
            <button disabled={loading}>{loading ? 'Loading...' : 'Find prices'}</button>
            {errors.general && <p className="error" role="alert">{errors.general}</p>}
        </form>
        {quotes && (quotes.length === 0 ? <p>No prices available for this range.</p> : <section>
            <h2>{resultSymbol}{isDemo ? ' - sample data' : ''}</h2>
            <Bar data={{ labels: quotes.map(q => q.date), datasets: [
                { label: 'Open', data: quotes.map(q => q.open), backgroundColor: '#236e87' },
                { label: 'Close', data: quotes.map(q => q.close), backgroundColor: '#d88b50' },
            ] }} />
            <div className="table-wrap"><table><thead><tr>{['Date', 'Open', 'High', 'Low', 'Close', 'Volume'].map(h => <th key={h}>{h}</th>)}</tr></thead>
                <tbody>{quotes.map(q => <tr key={q.date}><td>{q.date}</td><td>{q.open}</td><td>{q.high}</td><td>{q.low}</td><td>{q.close}</td><td>{q.volume}</td></tr>)}</tbody>
            </table></div>
        </section>)}
    </div>;
}

const root = document.getElementById('root');
if (root) createRoot(root).render(<App />);
