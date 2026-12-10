import {useState} from 'react';
import {api,fields,roles,Metric} from './shared';

const states = {pending:'Chờ duyệt',approved:'Đã duyệt',rejected:'Cần sửa',local:'Trên thiết bị'};
function CardEditor({cards,categories,child,run,load,busy,guest}){
    const [edit,setEdit] = useState(null);
    return <>
        <section className="panel"><h2>{edit ? 'Sửa thẻ giao tiếp' : 'Tạo thẻ giao tiếp'}</h2>
            <form className="grid" key={edit?.id || 'new'} onSubmit={event => {
                event.preventDefault();const form = event.currentTarget;const data = new FormData(form);
                if(child)data.set('child_id',child);
                run(async () => {await api('cards'+(edit ? '/'+edit.id : ''),'POST',data);form.reset();setEdit(null);await load();},guest ? 'Đã lưu thẻ trên thiết bị.' : 'Đã gửi thẻ để duyệt.');
            }}>
                <label>Tên thẻ<input name="label" defaultValue={edit?.label} maxLength="60" required/></label>
                <label>Từ hoặc câu đọc<input name="spoken" defaultValue={edit?.spoken} maxLength="160" required/></label>
                <label>Danh mục<select name="category_id" defaultValue={edit?.category_id} required>{categories.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                <label>Biểu tượng<input name="icon" defaultValue={edit?.icon || '💬'} maxLength="16" required/></label>
                {guest ? <p>Thẻ chữ và biểu tượng lưu trên thiết bị. Đăng nhập để tải ảnh/âm thanh và gửi thẻ duyệt.</p> : <><label>Ảnh (JPG, PNG, WebP)<input type="file" name="image" accept="image/jpeg,image/png,image/webp"/></label><label>Âm thanh (MP3, WAV, OGG, M4A)<input type="file" name="audio" accept=".mp3,.wav,.ogg,.m4a"/></label></>}
                <div className="actions"><button className="primary" disabled={busy || !categories.length}>{guest ? 'Lưu trên thiết bị' : 'Gửi duyệt'}</button>{edit && <button type="button" onClick={() => setEdit(null)}>Hủy sửa</button>}</div>
            </form>
        </section>
        {!!cards.length && <section className="panel"><h2>Thẻ đã tạo</h2><ul className="rows">{cards.map(card => <li key={card.id}><span>{card.icon} {card.label} · {states[card.status]}{card.review_note && ' · '+card.review_note}</span><button onClick={() => setEdit(card)}>Sửa thẻ</button></li>)}</ul></section>}
    </>;
}

export function Manage({data,child,profile,run,load,busy}){
    const [add,setAdd] = useState(false), adding = !profile || add;
    return <><h1>Quản lý hồ sơ và bộ thẻ</h1>
        <section className="panel"><div className="between"><h2>{adding ? 'Tạo hồ sơ trẻ' : 'Hồ sơ trẻ #'+child}</h2>{profile && <button onClick={() => setAdd(!add)}>{add ? 'Về hồ sơ hiện tại' : 'Thêm hồ sơ'}</button>}</div>
            <form key={adding ? 'new' : child} className="grid" onSubmit={event => {
                event.preventDefault();const input = fields(event);
                run(async () => {const result = await api(adding ? 'children' : 'children/'+child,adding ? 'POST' : 'PATCH',input);setAdd(false);await load(adding ? String(result.id) : child);},'Đã lưu hồ sơ.');
            }}>
                <label>Tên gọi của trẻ<input name="name" defaultValue={adding ? '' : profile.name} maxLength="60" required/></label>
                <label>Tốc độ đọc<input type="number" name="voice_rate" defaultValue={adding ? .9 : profile.voice_rate} min=".5" max="1.5" step=".01" required/></label>
                <button className="primary" disabled={busy}>Lưu hồ sơ</button>
            </form>
        </section>
        {profile && data.user.role === 'parent' && <section className="panel"><h2>Chia sẻ hồ sơ với giáo viên</h2>
            <form className="grid" onSubmit={event => {event.preventDefault();const input = fields(event);input.enabled = input.enabled === 'yes';run(() => api('children/'+child+'/teacher','PUT',input),'Đã cập nhật quyền của giáo viên.');}}>
                <label>Email giáo viên<input name="email" type="email" required/></label>
                <label>Quyền truy cập<select name="enabled"><option value="yes">Cấp quyền</option><option value="no">Thu hồi</option></select></label>
                <button disabled={busy}>Cập nhật quyền</button>
            </form>
        </section>}
        {profile && <CardEditor guest={data.user.role === 'guest'} cards={data.ownCards} categories={data.categories} {...{child,run,load,busy}}/>}
    </>;
}

export function Admin({data,run,load,busy}){
    const [page,setPage] = useState('review'), [edit,setEdit] = useState(null), [role,setRole] = useState('parent');
    const {cards,users,lessons,categories,childCount} = data.admin;
    const submit = (path,method,input,clear) => run(async () => {await api('admin/'+path,method,input);clear?.();await load();},'Đã cập nhật.');
    function editSubmit(event,table,transform = input => input){
        event.preventDefault();const form = event.currentTarget;
        submit(table+(edit ? '/'+edit.id : ''),edit ? 'PATCH' : 'POST',transform(fields(event)),() => {form.reset();setEdit(null);});
    }
    const save = <div className="actions"><button className="primary" disabled={busy}>Lưu</button>{edit && <button type="button" onClick={() => setEdit(null)}>Hủy</button>}</div>;
    return <><h1>Quản trị SpeakWithMe</h1>
        <div className="metrics"><Metric label="Tài khoản" value={users.length}/><Metric label="Hồ sơ trẻ" value={childCount}/><Metric label="Thẻ chờ duyệt" value={cards.filter(item => item.status === 'pending').length}/></div>
        <div className="filters">{[['review','Duyệt nội dung'],['cards','Thư viện thẻ'],['categories','Danh mục'],['lessons','Bài tập'],['users','Tài khoản']].map(([key,label]) => <button key={key} aria-pressed={page === key} onClick={() => {setPage(key);setEdit(null);}}>{label}</button>)}</div>
        {page === 'review' && <section className="panel"><h2>Duyệt nội dung</h2>{!cards.length && <p>Chưa có thẻ.</p>}
            {[...cards.filter(c => c.status !== 'approved'),...cards.filter(c => c.status === 'approved')].map(card => <details key={card.id}>
                <summary>{card.icon} {card.label} · {states[card.status]} · {card.child_id ? 'Thẻ cá nhân' : 'Thẻ thư viện'}</summary>
                <p>{card.spoken}</p>{card.image && <img className="preview" src={card.image} alt={card.label}/>}
                {card.audio && <audio controls src={card.audio}/>}
                <form className="grid" key={card.status+card.review_note} onSubmit={event => {event.preventDefault();submit('cards/'+card.id,'PATCH',fields(event));}}>
                    <label>Trạng thái<select name="status" defaultValue={card.status}>{Object.entries(states).map(([key,label]) => <option key={key} value={key}>{label}</option>)}</select></label>
                    <label>Ghi chú khi yêu cầu sửa<input name="review_note" defaultValue={card.review_note || ''} maxLength="240"/></label>
                    <button className="primary" disabled={busy}>Lưu quyết định</button>
                </form>
            </details>)}</section>}
        {page === 'cards' && <CardEditor cards={cards.filter(card => !card.child_id)} {...{categories,run,load,busy}}/>}
        {page === 'categories' && <section className="panel"><h2>{edit ? 'Sửa danh mục' : 'Tạo danh mục'}</h2>
            <form className="grid" key={edit?.id || 'category'} onSubmit={event => editSubmit(event,'categories')}>
                <label>Tên danh mục<input name="name" maxLength="60" required defaultValue={edit?.name}/></label>
                <label>Biểu tượng<input name="icon" maxLength="16" required defaultValue={edit?.icon || '💬'}/></label>{save}
            </form>
            <ul className="rows">{categories.map(item => <li key={item.id}>{item.icon} {item.name}<button onClick={() => setEdit(item)}>Sửa</button></li>)}</ul>
        </section>}
        {page === 'lessons' && <section className="panel"><h2>{edit ? 'Sửa bài tập' : 'Tạo bài tập'}</h2>
            <form className="grid" key={edit?.id || 'lesson'} onSubmit={event => editSubmit(event,'lessons',input => ({
                ...input, choices:input.choices.split(/\r?\n/).map(line => line.trim()).filter(Boolean),answer:Number(input.answer)-1,published:input.published === 'yes'
            }))}>
                <label>Tên bài<input name="title" required maxLength="100" defaultValue={edit?.title}/></label>
                <label>Câu hỏi<input name="prompt" required maxLength="200" defaultValue={edit?.prompt}/></label>
                <label>Lựa chọn (2–6 dòng)<textarea name="choices" rows="4" required defaultValue={edit?.choices.join('\n')}/></label>
                <label>Số thứ tự đáp án đúng<input type="number" name="answer" min="1" max="6" required defaultValue={(edit?.answer ?? 0)+1}/></label>
                <label>Hiển thị<select name="published" defaultValue={edit?.published ? 'yes' : 'no'}><option value="no">Bản nháp</option><option value="yes">Đã xuất bản</option></select></label>{save}
            </form>
            <ul className="rows">{lessons.map(item => <li key={item.id}>{item.title} · {item.published ? 'Đã xuất bản' : 'Bản nháp'}<button onClick={() => setEdit(item)}>Sửa</button></li>)}</ul>
        </section>}
        {page === 'users' && <section className="panel"><h2>Tạo tài khoản</h2>
            <form className="grid" onSubmit={event => {event.preventDefault();const form = event.currentTarget;submit('users','POST',fields(event),() => {form.reset();setRole('parent');});}}>
                <label>Tên gọi<input name="name" required maxLength="100"/></label>
                <label>Email<input type="email" name="email" required/></label>
                <label>Mật khẩu (ít nhất 12 ký tự)<input type="password" name="password" minLength="12" maxLength="72" autoComplete="new-password" required/></label>
                <label>Vai trò<select name="role" value={role} onChange={event => setRole(event.target.value)}>{Object.entries(roles).map(([key,label]) => <option key={key} value={key}>{label}</option>)}</select></label>
                {role === 'child' && <label>Mã hồ sơ trẻ<input name="child_id" type="number" min="1" required/></label>}
                <button className="primary" disabled={busy}>Tạo tài khoản</button>
            </form>
            <ul className="rows">{users.map(user => <li key={user.id}><span>{user.name} · {roles[user.role]}<br/><small>{user.email}</small></span>{user.id !== data.user.id &&
                <button disabled={busy} onClick={() => submit('users/'+user.id,'PATCH',{active:!user.active})}>{user.active ? 'Khóa' : 'Mở khóa'}</button>}</li>)}</ul>
        </section>}
    </>;
}

