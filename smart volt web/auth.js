const SUPABASE_URL = 'https://xweqtqlfvwihoesqimwu.supabase.co';
const SUPABASE_KEY = 'sb_publishable_tEDd-GsFZFSFK-9zqojzIQ_V1wPQKJP';
const supabase = window.supabase.createClient(SUPABASE_URL, SUPABASE_KEY);

function togglePassword(id) {
    const el = document.getElementById(id);
    if (el.type === "password") { el.type = "text"; } else { el.type = "password"; }
}

if(document.getElementById('register-form')) {
    document.getElementById('register-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const email = document.getElementById('email').value;
        const password = document.getElementById('password').value;
        const confirm = document.getElementById('confirm-password').value;
        const fullName = document.getElementById('fullname').value;
        const phone = document.getElementById('phone').value;
        const hometype = document.getElementById('hometype').value;

        if (password !== confirm) { alert("Passwords do not match!"); return; }

        const { data, error } = await supabase.auth.signUp({
            email: email,
            password: password,
            options: {
                data: { full_name: fullName, phone_number: phone, home_type: hometype }
            }
        });
        if(error) alert(error.message);
        else { alert("Account created! Please login."); window.location.href = "login.html"; }
    });
}

if(document.getElementById('login-form')) {
    document.getElementById('login-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const email = document.getElementById('email').value;
        const password = document.getElementById('password').value;
        
        const { data, error } = await supabase.auth.signInWithPassword({ email, password });
        if(error) alert(error.message);
        else { window.location.href = 'dashboard.html'; }
    });
}

if(document.getElementById('forgot-form')) {
    document.getElementById('forgot-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const email = document.getElementById('email').value;
        const { data, error } = await supabase.auth.resetPasswordForEmail(email);
        if(error) alert(error.message);
        else document.getElementById('reset-msg').style.display = 'block';
    });
}

