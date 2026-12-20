export default function Footer() {
  return (
    <footer className="footer">
      <div className="container-fluid">
        <div className="row">
          <div className="col-sm-6">© {new Date().getFullYear()} DholpurFresh.</div>
          <div className="col-sm-6">
            <div className="text-sm-end d-none d-sm-block">Bhole Baba Milk Food Industries Dholpur Pvt Ltd</div>
          </div>
        </div>
      </div>
    </footer>
  );
}
