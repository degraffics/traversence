import re,sys,html
src,out,admin=sys.argv[1],sys.argv[2],sys.argv[3]=='1'
s=open(src).read()
a=s.index('<span class="eg-mw">'); 
# end of eg-mw: the menu span closes with </span></span>
b=s.index('</span></span>',s.index('class="eg-ml"',a))
# find balanced end
depth=0;k=a
for m in re.finditer(r'<span\b|</span>',s[a:]):
    depth+= 1 if m.group(0)=='<span' else -1
    if depth==0: k=a+m.end(); break
menu=s[a:k]; s=s[:a]+s[k:]
menu=re.sub(r'<button type="button" role="menuitem" data-eg-linkto>.*?</button>','',menu,flags=re.S)
menu=re.sub(r'<a role="menuitem" href="/claim\.php[^"]*">.*?</a>','',menu,flags=re.S)
menu=re.sub(r'<span class="eg-mo" role="menuitem" aria-disabled="true"><svg.*?</svg><span>Claim<small>.*?</small></span></span>','',menu,flags=re.S)
j=s.index('<div class="lv-acts" id="lv-tk-l">'); e=s.index('\n    </div>',j)
items=s[j+len('<div class="lv-acts" id="lv-tk-l">'):e]
items=re.sub(r'<button type="button" class="lv-a" data-qr.*?</button>','',items,flags=re.S)
items=items.replace('class="lv-a" ','role="menuitem" ').replace('<span class="lv-al">','').replace('</span></a>','</a>').replace('</span></button>','</button>')
items=items.replace('role="menuitem" id="lv-map" title="See on map" aria-label="See on map"','role="menuitem" data-eg-click="#lv-map"')
items=items.replace(">Save contact</a>",">Save to phone contacts</a>")
qr='<button type="button" role="menuitem" data-eg-qr-m><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>QR code</button>'
ab=re.search(r'<span data-contact-save="[^"]*" data-link-label="[^"]*"></span>',menu).group(0); menu=menu.replace(ab,''); items=items+ab
share_i=menu.index('<button type="button" role="menuitem" data-eg-share-m>')
menu=menu[:share_i]+items+menu[share_i:]
se=menu.index('</button>',menu.index('data-eg-share-m'))+len('</button>')
menu=menu[:se]+qr+menu[se:]
if admin:
    ed='<a role="menuitem" href="/admin/listing-edit.php?id=1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>Edit listing (admin)</a>'
    menu=menu[:-len('</span></span>')]+ed+'</span></span>'
menu=menu.replace('<span class="eg-mw">','<span class="eg-mw" data-link-extra data-eg-title="T">',1).replace('title="More: the map, directions, a trip" aria-label="More tools"','title="Call, directions, map and more" aria-label="Call, directions, map and more"')
# replace card toolkit
t0=s.index('<button type="button" class="tv-extra lv-tk-b"'); t1=s.index('</div>\n  </div>',s.index('id="lv-tk"'))+len('</div>\n  </div>')
s=s[:t0]+menu+'<button type="button" id="lv-map" hidden aria-hidden="true" tabindex="-1"></button>'+s[t1:]
if admin: pass
s=s.replace('</style>','  .lv-card .eg-mw.tv-extra::before{content:none}.lv-card .eg-mw.tv-extra .eg-more{position:relative;border:0;background:none;padding:0!important;width:100%;height:100%;justify-content:center;color:inherit;font-size:.9rem}.lv-card .eg-mw.tv-extra .eg-more::before{content:"";position:absolute;inset:-7px}\n</style>',1)
s=re.sub(r'Are you the owner\? <a[^>]*>Claim it</a> to add photos, hours and more\.','Are you the owner? Claim it with the button at the top of the page to add photos, hours and more.',s)
s=s.replace('<head>','<head><base href="https://traversence.com/">',1)
open(out,'w').write(s)
print(menu.count('role="menuitem"'), 'items')
