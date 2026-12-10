import {lazy,Suspense,useEffect,useState} from 'react';
import {createRoot} from 'react-dom/client';
import {Board,Schedule,Practice,Progress} from './child';
import {guestMode,guestWorkspace} from './guest';
import {api,fields,roles} from './shared';
const Manage = lazy(() => import('./manage').then(module => ({default:module.Manage})));
const Admin = lazy(() => import('./manage').then(module => ({default:module.Admin})));
import './style.css';

function Brand(){return <div className="brand"><span aria-hidden="true">✦</span><div>Tiếng nói của em<small>SpeakWithMe</small></div></div>;}

function App(){
    const [data,setData] = useState(null), [child,setChild] = useState(''), [page,setPage] = useState('board');
    const [ready,setReady] = useState(false), [busy,setBusy] = useState(false), [notice,setNotice] = useState({});
    const [authMode,setAuthMode] = useState(null);
    const admin = location.pathname === '/admin';

    async function load(id = child, initial = false){
        let workspace = await api((admin ? 'workspace' : 'public/workspace')+(id ? '?child='+encodeURIComponent(id) : ''));
        guestMode(Boolean(workspace.guest));
        if(workspace.guest)workspace = guestWorkspace(workspace,id);
        if(initial && workspace.children.length){
            id = String(workspace.children[0].id);
            workspace = workspace.guest ? guestWorkspace(workspace,id) : await api('workspace?child='+id);
        }
        if(admin && workspace.user.role === 'admin') workspace.admin = await api('admin');
        setChild(id);
        setData(workspace);
    }
    useEffect(() => {
        load('',true).catch(error => {if(error.status !== 401) setNotice({error:true,text:error.message});}).finally(() => setReady(true));
    },[]);
    async function run(action,success){
        setBusy(true); setNotice({});
        try { await action(); if(success) setNotice({text:success}); }
        catch(error){setNotice({error:true,text:error.message}); if(error.status === 401) setData(null);}
        finally {setBusy(false);}
    }

    const feedback = <p className={'notice '+(notice.error ? 'error' : '')} role={notice.error ? 'alert' : 'status'}>{notice.text}</p>;
    if(!ready) return <main><p role="status">Đang tải…</p></main>;
    if(!data && !admin) return <main><Brand/>{feedback}<button disabled={busy} onClick={() => run(() => load('',true))}>Thử tải lại bảng giao tiếp</button></main>;
    if((admin && !data) || authMode) return <main className="signin">
        <section className="intro"><Brand/><span className="art" aria-hidden="true">💬</span><h1>Mỗi hình là một lời em muốn nói.</h1><p>Chọn thẻ, ghép câu và chia sẻ điều em cần.</p></section>
        <section className="panel login"><h2>{admin ? 'Đăng nhập quản trị' : authMode === 'register' ? 'Tạo tài khoản' : 'Đăng nhập'}</h2>{feedback}
            <form onSubmit={event => {event.preventDefault();const input = fields(event);run(async () => {await api(authMode === 'register' ? 'register' : 'login','POST',input);guestMode(false);await load('',true);setPage('board');setAuthMode(null);});}}>
                {authMode === 'register' && <><label>Tên của bạn<input name="name" maxLength="100" autoComplete="name" required/></label><label>Vai trò<select name="role"><option value="parent">Phụ huynh</option><option value="teacher">Giáo viên</option></select></label></>}
                <label>Email<input name="email" type="email" autoComplete="username" required/></label>
                <label>Mật khẩu<input name="password" type="password" minLength={authMode === 'register' ? 12 : undefined} maxLength="72" autoComplete={authMode === 'register' ? 'new-password' : 'current-password'} required/></label>
                {authMode === 'register' && <><label>Nhập lại mật khẩu<input name="password_confirmation" type="password" minLength="12" maxLength="72" autoComplete="new-password" required/></label><p>Hãy dùng tên của người lớn. Dữ liệu dùng thử trên thiết bị không tự chuyển vào tài khoản.</p></>}
                <button className="primary" disabled={busy}>{authMode === 'register' ? 'Tạo tài khoản' : 'Đăng nhập'}</button>
            </form>{admin ? <a href="/">Về trang giao tiếp</a> : <div className="actions"><button disabled={busy} onClick={()=>{setAuthMode(null);setNotice({});}}>Tiếp tục không đăng nhập</button><button disabled={busy} onClick={()=>{setAuthMode(authMode==='register'?'login':'register');setNotice({});}}>{authMode==='register'?'Đã có tài khoản':'Tạo tài khoản'}</button></div>}
        </section>
    </main>;

    const role = data.user.role, caregiver = ['parent','teacher','guest'].includes(role);
    const profile = data.children.find(item => String(item.id) === child);
    const tabs = [['board','💬 Giao tiếp'],['schedule','📅 Lịch của em'],['practice','🧩 Luyện tập'],...(caregiver ? [['manage','🗂 Quản lý'],['progress','📈 Tiến bộ']] : [])];
    const props = {data,child,profile,caregiver,run,load,busy};
    const Page = {board:Board,schedule:Schedule,practice:Practice,manage:Manage,progress:Progress}[page];

    return <><a className="skip" href="#main">Đến nội dung</a>
        <header><div className="top"><Brand/><div className="actions"><span>{data.user.name} · {roles[role]}</span>
            {role === 'guest' ? <><button disabled={busy} onClick={()=>setAuthMode('login')}>Đăng nhập</button><button className="primary" disabled={busy} onClick={()=>setAuthMode('register')}>Tạo tài khoản</button></> : <button disabled={busy} onClick={() => run(async () => {await api('logout','POST');guestMode(false);setChild('');setPage('board');if(admin)setData(null);else await load('',true);})}>Đăng xuất</button>}
        </div></div></header>
        {!admin && <nav className="nav" aria-label="Chức năng">
            {tabs.map(([id,label]) => <button key={id} disabled={busy} aria-current={page === id ? 'page' : undefined} onClick={() => {setPage(id);setNotice({});}}>{label}</button>)}
            {!!data.children.length && <label className="profile">Hồ sơ<select value={child} disabled={busy} onChange={event => {const id = event.target.value;run(() => load(id));}}>{data.children.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>}
        </nav>}
        <main id="main" tabIndex="-1">{feedback}
            {role === 'guest' && <p className="guest-note">Bạn có thể dùng ngay, không cần tài khoản. Hồ sơ, lịch và tiến bộ chỉ lưu trên trình duyệt này; xóa dữ liệu trình duyệt sẽ mất các mục đó. Đăng nhập để lưu hồ sơ trên server. Dữ liệu dùng thử không tự đồng bộ.</p>}
            <Suspense fallback={<p role="status">Đang tải chức năng…</p>}>
                {admin ? (data.admin ? <Admin {...props}/> : <p>Bạn cần tài khoản quản trị. <a href="/">Về trang giao tiếp</a></p>)
                : child || ['board','manage'].includes(page) ? <Page key={child+page} {...props}/> : <p>Chọn hoặc tạo hồ sơ trẻ để tiếp tục.</p>}
            </Suspense>
        </main></>;
}
createRoot(document.querySelector('#app')).render(<App/>);

