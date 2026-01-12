# 📱 DAILY WIN FRONTEND IMPLEMENTATION

## FOR YOUR BUILDER - Complete Daily Win Widget & Settings

---

## 🎯 OVERVIEW

The Daily Win system sends WhatsApp messages every morning with:
- Yesterday's performance (orders, revenue, DSR)
- Today's live situation (pending orders, rescheduled, urgent)
- Actionable tips to improve DSR
- Monthly progress tracking

---

## 📡 BACKEND API ENDPOINTS (READY TO USE)

```javascript
// All endpoints use: /wp-json/systemforce/v1/

// Get Daily Win preferences
GET /daily-win/preferences
Response: {
  enabled: true,
  whatsapp_enabled: true,
  email_enabled: false,
  preferred_time: "07:00",
  phone_number: "08012345678",
  streak_count: 5,
  last_sent_at: "2025-01-11 07:00:00"
}

// Update preferences
POST /daily-win/preferences
Body: {
  enabled: true,
  whatsapp_enabled: true,
  preferred_time: "07:00",
  phone_number: "08012345678"
}

// Get stats for dashboard widget
GET /daily-win/stats
Response: {
  // Yesterday
  yesterday_orders: 47,
  yesterday_revenue: 890000,
  yesterday_dsr: 96,
  yesterday_failed: 2,
  
  // Today live
  today_new_orders: 18,
  awaiting_confirmation: 8,
  rescheduled_orders: 5,
  ready_for_dispatch: 12,
  urgent_orders: 3,
  out_for_delivery: 4,
  delivered_today: 2,
  revenue_today: 45000,
  
  // DSR trends
  this_week_dsr: 94,
  last_week_dsr: 89,
  month_dsr: 91,
  dsr_change: 5,
  
  // Monthly
  month_to_date_revenue: 15200000,
  month_target: 18000000,
  days_left: 6,
  daily_target_needed: 467000,
  month_progress: 84,
  
  // Tips data
  orders_by_area: [
    { area: "Lekki", count: 6 },
    { area: "Surulere", count: 4 }
  ],
  inactive_customers: 12,
  streak: 5
}

// Send test message
POST /daily-win/test
Response: { success: true, message_id: "wamid.xxx" }

// Get history
GET /daily-win/history?limit=10
Response: [
  { sent_at: "2025-01-11 07:00:00", status: "sent", message_preview: "..." }
]
```

---

## 🎨 COMPONENT 1: DASHBOARD WIDGET

### File: `src/components/dashboard/DailyWinWidget.jsx`

```jsx
import React, { useState, useEffect } from 'react';
import { 
  TrendingUp, TrendingDown, Package, Truck, Clock, 
  AlertTriangle, CheckCircle, DollarSign, Target,
  Flame, ArrowRight, RefreshCw
} from 'lucide-react';
import api from '../../services/api';
import { Link } from 'react-router-dom';

export default function DailyWinWidget() {
  const [stats, setStats] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  useEffect(() => {
    fetchStats();
  }, []);

  const fetchStats = async () => {
    try {
      setLoading(true);
      const { data } = await api.get('/daily-win/stats');
      setStats(data);
      setError(null);
    } catch (err) {
      setError('Failed to load stats');
      console.error(err);
    } finally {
      setLoading(false);
    }
  };

  if (loading) {
    return (
      <div className="bg-white rounded-xl shadow-sm p-6 animate-pulse">
        <div className="h-6 bg-gray-200 rounded w-1/3 mb-4"></div>
        <div className="space-y-3">
          <div className="h-4 bg-gray-200 rounded"></div>
          <div className="h-4 bg-gray-200 rounded w-5/6"></div>
        </div>
      </div>
    );
  }

  if (error) {
    return (
      <div className="bg-white rounded-xl shadow-sm p-6">
        <p className="text-red-500">{error}</p>
        <button onClick={fetchStats} className="text-blue-600 mt-2">Retry</button>
      </div>
    );
  }

  const dsrColor = stats.yesterday_dsr >= 95 ? 'text-green-600' : 
                   stats.yesterday_dsr >= 85 ? 'text-blue-600' : 
                   stats.yesterday_dsr >= 75 ? 'text-yellow-600' : 'text-red-600';

  return (
    <div className="bg-gradient-to-br from-blue-600 to-indigo-700 rounded-xl shadow-lg p-6 text-white">
      {/* Header */}
      <div className="flex justify-between items-start mb-6">
        <div>
          <h2 className="text-lg font-semibold opacity-90">Daily Performance</h2>
          <p className="text-3xl font-bold mt-1">
            {stats.yesterday_dsr}% <span className="text-lg font-normal opacity-75">DSR</span>
          </p>
          {stats.streak > 0 && (
            <div className="flex items-center gap-1 mt-2 text-yellow-300">
              <Flame className="w-4 h-4" />
              <span className="text-sm font-medium">{stats.streak}-day streak!</span>
            </div>
          )}
        </div>
        <button 
          onClick={fetchStats}
          className="p-2 hover:bg-white/10 rounded-lg transition-colors"
          title="Refresh"
        >
          <RefreshCw className="w-5 h-5 opacity-75" />
        </button>
      </div>

      {/* Yesterday Summary */}
      <div className="grid grid-cols-3 gap-4 mb-6">
        <StatCard 
          icon={CheckCircle} 
          value={stats.yesterday_orders} 
          label="Delivered" 
        />
        <StatCard 
          icon={DollarSign} 
          value={`₦${(stats.yesterday_revenue / 1000).toFixed(0)}K`} 
          label="Revenue" 
        />
        <StatCard 
          icon={stats.dsr_change >= 0 ? TrendingUp : TrendingDown} 
          value={`${stats.dsr_change >= 0 ? '+' : ''}${stats.dsr_change}%`} 
          label="DSR Change"
          highlight={stats.dsr_change > 0}
        />
      </div>

      {/* Today's Situation */}
      <div className="bg-white/10 rounded-lg p-4 mb-4">
        <h3 className="text-sm font-medium opacity-75 mb-3">Today's Situation</h3>
        <div className="grid grid-cols-2 gap-3">
          <TodayStat icon={Package} value={stats.today_new_orders} label="New Orders" />
          <TodayStat icon={Clock} value={stats.awaiting_confirmation} label="To Confirm" warning={stats.awaiting_confirmation > 5} />
          <TodayStat icon={RefreshCw} value={stats.rescheduled_orders} label="Rescheduled" warning={stats.rescheduled_orders > 3} />
          <TodayStat icon={AlertTriangle} value={stats.urgent_orders} label="Urgent" warning={stats.urgent_orders > 0} />
        </div>
      </div>

      {/* Monthly Progress */}
      <div className="mb-4">
        <div className="flex justify-between text-sm mb-2">
          <span className="opacity-75">Monthly Target</span>
          <span className="font-medium">{stats.month_progress}%</span>
        </div>
        <div className="h-2 bg-white/20 rounded-full overflow-hidden">
          <div 
            className={`h-full transition-all duration-500 ${
              stats.month_progress >= 100 ? 'bg-green-400' : 
              stats.month_progress >= 80 ? 'bg-yellow-400' : 'bg-white'
            }`}
            style={{ width: `${Math.min(100, stats.month_progress)}%` }}
          />
        </div>
        <div className="flex justify-between text-xs mt-1 opacity-75">
          <span>₦{(stats.month_to_date_revenue / 1000000).toFixed(1)}M</span>
          <span>₦{(stats.month_target / 1000000).toFixed(0)}M</span>
        </div>
      </div>

      {/* Quick Tips */}
      {(stats.awaiting_confirmation > 0 || stats.rescheduled_orders > 0) && (
        <div className="bg-yellow-400/20 rounded-lg p-3 mb-4">
          <p className="text-sm font-medium text-yellow-100">
            💡 {stats.awaiting_confirmation > 0 
              ? `Confirm ${stats.awaiting_confirmation} orders before 11am for better DSR`
              : `Call ${stats.rescheduled_orders} rescheduled customers first`
            }
          </p>
        </div>
      )}

      {/* Action Link */}
      <Link 
        to="/settings/daily-win"
        className="flex items-center justify-center gap-2 bg-white/10 hover:bg-white/20 rounded-lg py-2 transition-colors text-sm"
      >
        Configure Daily Win <ArrowRight className="w-4 h-4" />
      </Link>
    </div>
  );
}

function StatCard({ icon: Icon, value, label, highlight }) {
  return (
    <div className={`text-center ${highlight ? 'text-green-300' : ''}`}>
      <Icon className="w-5 h-5 mx-auto mb-1 opacity-75" />
      <div className="text-xl font-bold">{value}</div>
      <div className="text-xs opacity-75">{label}</div>
    </div>
  );
}

function TodayStat({ icon: Icon, value, label, warning }) {
  return (
    <div className={`flex items-center gap-2 ${warning ? 'text-yellow-300' : ''}`}>
      <Icon className="w-4 h-4 opacity-75" />
      <div>
        <span className="font-semibold">{value}</span>
        <span className="text-xs opacity-75 ml-1">{label}</span>
      </div>
    </div>
  );
}
```

---

## 🎨 COMPONENT 2: SETTINGS PAGE

### File: `src/pages/settings/DailyWinSettings.jsx`

```jsx
import React, { useState, useEffect } from 'react';
import { 
  Bell, Clock, Phone, Mail, Save, Send, Check, X,
  MessageSquare, Flame, History
} from 'lucide-react';
import api from '../../services/api';
import { toast } from 'sonner';

export default function DailyWinSettings() {
  const [preferences, setPreferences] = useState({
    enabled: true,
    whatsapp_enabled: true,
    email_enabled: false,
    preferred_time: '07:00',
    phone_number: '',
    email: '',
  });
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [testing, setTesting] = useState(false);
  const [history, setHistory] = useState([]);

  useEffect(() => {
    fetchPreferences();
    fetchHistory();
  }, []);

  const fetchPreferences = async () => {
    try {
      const { data } = await api.get('/daily-win/preferences');
      setPreferences(data);
    } catch (err) {
      toast.error('Failed to load preferences');
    } finally {
      setLoading(false);
    }
  };

  const fetchHistory = async () => {
    try {
      const { data } = await api.get('/daily-win/history?limit=5');
      setHistory(data);
    } catch (err) {}
  };

  const handleSave = async () => {
    try {
      setSaving(true);
      await api.post('/daily-win/preferences', preferences);
      toast.success('Settings saved!');
    } catch (err) {
      toast.error('Failed to save settings');
    } finally {
      setSaving(false);
    }
  };

  const handleTestMessage = async () => {
    if (!preferences.phone_number) {
      toast.error('Please enter a phone number first');
      return;
    }
    
    try {
      setTesting(true);
      const { data } = await api.post('/daily-win/test');
      if (data.success) {
        toast.success('Test message sent! Check your WhatsApp');
      } else {
        toast.error(data.error || 'Failed to send test message');
      }
    } catch (err) {
      toast.error('Failed to send test message');
    } finally {
      setTesting(false);
    }
  };

  const timeOptions = [];
  for (let h = 5; h <= 22; h++) {
    timeOptions.push(`${h.toString().padStart(2, '0')}:00`);
  }

  if (loading) {
    return <div className="p-6">Loading...</div>;
  }

  return (
    <div className="max-w-2xl mx-auto p-6">
      <div className="mb-8">
        <h1 className="text-2xl font-bold text-gray-900">Daily Win Settings</h1>
        <p className="text-gray-600 mt-1">
          Get your daily performance summary and motivation via WhatsApp
        </p>
      </div>

      {/* Streak Banner */}
      {preferences.streak_count > 0 && (
        <div className="bg-gradient-to-r from-orange-500 to-red-500 rounded-xl p-4 mb-6 text-white flex items-center gap-3">
          <Flame className="w-8 h-8" />
          <div>
            <div className="font-bold text-lg">{preferences.streak_count}-Day Streak! 🔥</div>
            <div className="text-sm opacity-90">Keep it going!</div>
          </div>
        </div>
      )}

      {/* Settings Card */}
      <div className="bg-white rounded-xl shadow-sm border p-6 mb-6">
        <h2 className="text-lg font-semibold mb-4 flex items-center gap-2">
          <Bell className="w-5 h-5 text-blue-600" />
          Notification Settings
        </h2>

        {/* Enable Toggle */}
        <div className="flex items-center justify-between py-4 border-b">
          <div>
            <div className="font-medium">Enable Daily Win</div>
            <div className="text-sm text-gray-500">Receive daily performance messages</div>
          </div>
          <button
            onClick={() => setPreferences({ ...preferences, enabled: !preferences.enabled })}
            className={`relative w-12 h-6 rounded-full transition-colors ${
              preferences.enabled ? 'bg-blue-600' : 'bg-gray-300'
            }`}
          >
            <div className={`absolute top-1 w-4 h-4 bg-white rounded-full transition-transform ${
              preferences.enabled ? 'left-7' : 'left-1'
            }`} />
          </button>
        </div>

        {/* WhatsApp Toggle */}
        <div className="flex items-center justify-between py-4 border-b">
          <div className="flex items-center gap-3">
            <MessageSquare className="w-5 h-5 text-green-600" />
            <div>
              <div className="font-medium">WhatsApp</div>
              <div className="text-sm text-gray-500">Get messages on WhatsApp</div>
            </div>
          </div>
          <button
            onClick={() => setPreferences({ ...preferences, whatsapp_enabled: !preferences.whatsapp_enabled })}
            className={`relative w-12 h-6 rounded-full transition-colors ${
              preferences.whatsapp_enabled ? 'bg-green-600' : 'bg-gray-300'
            }`}
          >
            <div className={`absolute top-1 w-4 h-4 bg-white rounded-full transition-transform ${
              preferences.whatsapp_enabled ? 'left-7' : 'left-1'
            }`} />
          </button>
        </div>

        {/* Phone Number */}
        <div className="py-4 border-b">
          <label className="block font-medium mb-2 flex items-center gap-2">
            <Phone className="w-4 h-4" />
            WhatsApp Number
          </label>
          <input
            type="tel"
            value={preferences.phone_number}
            onChange={(e) => setPreferences({ ...preferences, phone_number: e.target.value })}
            placeholder="08012345678"
            className="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
          />
          <p className="text-xs text-gray-500 mt-1">Nigerian format: 08012345678</p>
        </div>

        {/* Preferred Time */}
        <div className="py-4 border-b">
          <label className="block font-medium mb-2 flex items-center gap-2">
            <Clock className="w-4 h-4" />
            Preferred Time
          </label>
          <select
            value={preferences.preferred_time}
            onChange={(e) => setPreferences({ ...preferences, preferred_time: e.target.value })}
            className="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500"
          >
            {timeOptions.map(time => (
              <option key={time} value={time}>
                {time} {parseInt(time) < 12 ? 'AM' : 'PM'}
              </option>
            ))}
          </select>
          <p className="text-xs text-gray-500 mt-1">When should we send your Daily Win?</p>
        </div>

        {/* Email Toggle (Coming Soon) */}
        <div className="flex items-center justify-between py-4 opacity-50">
          <div className="flex items-center gap-3">
            <Mail className="w-5 h-5 text-blue-600" />
            <div>
              <div className="font-medium">Email</div>
              <div className="text-sm text-gray-500">Coming soon</div>
            </div>
          </div>
          <span className="text-xs bg-gray-200 px-2 py-1 rounded">Soon</span>
        </div>
      </div>

      {/* Actions */}
      <div className="flex gap-3 mb-8">
        <button
          onClick={handleSave}
          disabled={saving}
          className="flex-1 bg-blue-600 text-white py-3 rounded-lg font-medium hover:bg-blue-700 disabled:opacity-50 flex items-center justify-center gap-2"
        >
          {saving ? (
            <>Saving...</>
          ) : (
            <><Save className="w-5 h-5" /> Save Settings</>
          )}
        </button>
        <button
          onClick={handleTestMessage}
          disabled={testing || !preferences.phone_number}
          className="px-6 bg-green-600 text-white py-3 rounded-lg font-medium hover:bg-green-700 disabled:opacity-50 flex items-center gap-2"
        >
          {testing ? (
            <>Sending...</>
          ) : (
            <><Send className="w-5 h-5" /> Test</>
          )}
        </button>
      </div>

      {/* History */}
      {history.length > 0 && (
        <div className="bg-white rounded-xl shadow-sm border p-6">
          <h2 className="text-lg font-semibold mb-4 flex items-center gap-2">
            <History className="w-5 h-5 text-gray-600" />
            Recent Messages
          </h2>
          <div className="space-y-3">
            {history.map((item, idx) => (
              <div key={idx} className="flex items-start gap-3 py-2 border-b last:border-0">
                {item.status === 'sent' ? (
                  <Check className="w-5 h-5 text-green-600 flex-shrink-0" />
                ) : (
                  <X className="w-5 h-5 text-red-600 flex-shrink-0" />
                )}
                <div className="flex-1 min-w-0">
                  <div className="text-sm font-medium">
                    {new Date(item.sent_at).toLocaleDateString('en-NG', {
                      weekday: 'short',
                      month: 'short',
                      day: 'numeric',
                      hour: '2-digit',
                      minute: '2-digit'
                    })}
                  </div>
                  <div className="text-xs text-gray-500 truncate">
                    {item.message_preview?.substring(0, 100)}...
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Sample Message Preview */}
      <div className="mt-8 p-4 bg-gray-100 rounded-xl">
        <h3 className="font-medium mb-2">Sample Daily Win Message:</h3>
        <pre className="text-xs bg-white p-3 rounded-lg overflow-x-auto whitespace-pre-wrap font-mono text-gray-700">
{`Good morning! ☀️

━━━━━━━━━━━━━━━━━━
📊 YESTERDAY'S RESULTS
━━━━━━━━━━━━━━━━━━
✅ 47 orders delivered
💰 ₦890,000 collected
🎯 96% DSR
🌟 EXCELLENT DSR!

━━━━━━━━━━━━━━━━━━
📦 TODAY'S SITUATION
━━━━━━━━━━━━━━━━━━
🆕 18 new orders
📞 8 awaiting confirmation
🔄 5 rescheduled
⏰ 3 URGENT

💡 TIPS TO IMPROVE DSR
• Confirm orders before 11am
• Call rescheduled customers first

You've got this! 💪🚀`}
        </pre>
      </div>
    </div>
  );
}
```

---

## 🛣️ ADD ROUTE

### File: `src/App.jsx` or router config

```jsx
import DailyWinSettings from './pages/settings/DailyWinSettings';

// Add to routes:
<Route path="/settings/daily-win" element={<DailyWinSettings />} />
```

---

## 📱 ADD TO DASHBOARD

### File: `src/pages/dashboard/Dashboard.jsx`

```jsx
import DailyWinWidget from '../../components/dashboard/DailyWinWidget';

// In the dashboard layout:
<div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
  {/* Main content - 2 cols */}
  <div className="lg:col-span-2">
    {/* Existing dashboard content */}
  </div>
  
  {/* Sidebar - 1 col */}
  <div className="space-y-6">
    <DailyWinWidget />
    {/* Other widgets */}
  </div>
</div>
```

---

## 🔧 WHATSAPP SETUP (FOR ADMIN)

Tell the client to:

1. **Create Meta Business Account**
   - Go to business.facebook.com
   - Create or link business

2. **Set up WhatsApp Business API**
   - Go to developers.facebook.com
   - Create app with WhatsApp product
   - Get Phone Number ID and Access Token

3. **Configure in WordPress Admin**
   - Go to SystemForce > Settings > WhatsApp
   - Enter Access Token
   - Enter Phone Number ID
   - Test connection

---

## ✅ IMPLEMENTATION CHECKLIST

- [ ] Create `DailyWinWidget.jsx` component
- [ ] Create `DailyWinSettings.jsx` page
- [ ] Add route for `/settings/daily-win`
- [ ] Add widget to dashboard
- [ ] Add link in settings menu
- [ ] Test API endpoints
- [ ] Test with real phone number

---

## 📊 DSR BENCHMARKS

| DSR | Rating | Color |
|-----|--------|-------|
| 95%+ | Excellent | Green |
| 85-94% | Good | Blue |
| 75-84% | Average | Yellow |
| <75% | Needs Work | Red |

---

Good luck! 🚀
